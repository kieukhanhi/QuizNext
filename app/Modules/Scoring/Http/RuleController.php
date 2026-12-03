<?php

namespace App\Modules\Scoring\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Scoring\Application\RuleService;
use App\Modules\Scoring\Domain\LegacyReferences;
use App\Modules\Scoring\Domain\RuleDefinition;
use App\Modules\Scoring\Domain\ScoreCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class RuleController
{
    private function actor(Request $request, AccessControl $access): int
    {
        $id = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($id, 'scoring.manage'), 403);

        return $id;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $actor = $this->actor($request, $access);
        $versions = DB::table('scoring_rule_versions as v')->join('scoring_rules as r', 'r.id', '=', 'v.rule_id')->orderByDesc('v.id')->paginate(20, ['v.id', 'v.rule_id', 'v.revision', 'v.state', 'v.config', 'r.code', 'r.name'])->through(function ($row) use ($actor, $access): array {
            $config = json_decode((string) $row->config, true, 512, JSON_THROW_ON_ERROR);

            return ['id' => (int) $row->id, 'rule_id' => (int) $row->rule_id, 'revision' => (int) $row->revision, 'state' => $row->state, 'code' => $row->code, 'name' => $row->name, 'definition' => $config['definition'], 'approval_reference' => $config['approval_reference'], 'can_publish' => $row->state === 'draft' && $actor !== (int) $config['author_id'] && $access->global($actor, 'scoring.publish'), 'latest' => (int) DB::table('scoring_rule_versions')->where('rule_id', $row->rule_id)->max('revision') === (int) $row->revision];
        });

        return Inertia::render('Scoring/Rules', ['versions' => $versions, 'references' => LegacyReferences::all()]);
    }

    public function draft(Request $request, AccessControl $access, RuleService $service, ?int $rule = null): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate(['code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('scoring_rules', 'code')->ignore($rule)], 'name' => ['required', 'string', 'max:255'], 'revision' => ['nullable', 'integer', 'min:1'], 'definition' => ['required', 'array']]);
        $service->draft($actor, $input, $rule);

        return redirect('/scoring/rules')->with('status', 'Đã lưu quy tắc nháp, chưa có hiệu lực.');
    }

    public function publish(Request $request, int $version, AccessControl $access, RuleService $service): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate(['approval_reference' => ['required', 'string', 'max:1000'], 'confirmed' => ['accepted']]);
        $service->publish($actor, $version, $input['approval_reference']);

        return redirect('/scoring/rules')->with('status', 'Đã công bố phiên bản quy tắc; không tự gán vào kỳ.');
    }

    public function simulate(Request $request, AccessControl $access, RuleDefinition $definition, ScoreCalculator $calculator): JsonResponse
    {
        $this->actor($request, $access);
        $input = $request->validate([
            'definition' => ['required', 'array'],
            'inputs' => ['required', 'array:performance,knowledge,attitude'],
            'inputs.*' => ['required', 'array:state,score,maximum'],
            'inputs.*.state' => ['required', 'in:ready,missing,exempt,disabled'],
            'inputs.*.score' => ['nullable', 'required_if:inputs.*.state,ready', 'regex:/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,6})?$/D'],
            'inputs.attitude.maximum' => ['nullable', 'required_if:inputs.attitude.state,ready', 'integer', 'between:1,5000000'],
        ]);
        foreach (['performance', 'knowledge', 'attitude'] as $key) {
            if (($input['inputs'][$key]['state'] ?? null) === 'ready' && ! isset($input['inputs'][$key]['score'])) {
                throw ValidationException::withMessages(['inputs' => 'Điểm nguồn bắt buộc với dữ liệu sẵn sàng.']);
            }
        }
        $rule = $definition->validate($input['definition']);

        return response()->json($calculator->calculate($rule, $input['inputs']));
    }
}
