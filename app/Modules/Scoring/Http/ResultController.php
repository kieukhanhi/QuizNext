<?php

namespace App\Modules\Scoring\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Scoring\Application\ResultService;
use App\Modules\Scoring\Contracts\PublishedScoreSource;
use App\Modules\Workflow\Contracts\ResultWorkflow;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ResultController
{
    private function actor(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }

    private function query(int $actor, AccessControl $access, ?int $cycle, bool $publishedOnly = false): Builder
    {
        $scope = $access->employeeIds($actor, 'scoring.read');
        abort_if($scope === [], 403);
        $manage = $access->global($actor, 'scoring.manage');
        $review = $access->employeeIds($actor, 'workflow.review');
        $q = DB::table('evaluation_results as r')->join('evaluation_participants as p', 'p.id', '=', 'r.participant_id')->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id')->leftJoin('published_result_pointers as x', 'x.result_id', '=', 'r.id')->where('r.origin', 'native');
        if ($scope !== null) {
            $q->whereIn('p.employee_id', $scope);
        }
        if ($cycle !== null) {
            $q->where('p.cycle_id', $cycle);
        }
        if ($publishedOnly || ! $manage) {
            $q->where(function ($sub) use ($review, $publishedOnly): void {
                $sub->where(fn ($published) => $published->whereNotNull('x.id')->where('r.state', 'published'));
                if (! $publishedOnly && $review !== []) {
                    $sub->orWhere(function ($pending) use ($review): void {
                        $pending->where('r.state', 'draft');
                        if ($review !== null) {
                            $pending->whereIn('p.employee_id', $review);
                        }
                    });
                }
            });
        }

        return $q;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $actor = $this->actor($request);
        $manage = $access->global($actor, 'scoring.manage');
        $filter = $request->validate(['cycle_id' => ['nullable', 'integer', 'min:1']]);
        $cycle = isset($filter['cycle_id']) ? (int) $filter['cycle_id'] : null;
        $rows = $this->query($actor, $access, $cycle)->orderByDesc('r.id')->paginate(25, ['r.id', 'r.participant_id', 'r.rule_version_id', 'r.revision', 'r.state', 'r.final_score', 'r.rating_code', 'r.intermediate_values', 'p.scope_snapshot', 'p.cycle_id', 'c.name as cycle_name'])->withQueryString()->through(function ($r): array {
            $s = json_decode((string) $r->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $v = json_decode((string) $r->intermediate_values, true, 512, JSON_THROW_ON_ERROR);

            return ['id' => (int) $r->id, 'participant_id' => (int) $r->participant_id, 'rule_version_id' => (int) $r->rule_version_id, 'revision' => (int) $r->revision, 'state' => $r->state, 'final_score' => $r->final_score === null ? null : number_format((float) $r->final_score, 6, '.', ''), 'rating_code' => $r->rating_code, 'rating_label' => $v['rating_label'], 'code' => $s['code'], 'full_name' => $s['full_name'], 'cycle_id' => (int) $r->cycle_id, 'cycle_name' => $r->cycle_name];
        });
        $candidates = [];
        $rules = [];
        $workflows = [];
        if ($manage) {
            $candidateQuery = DB::table('evaluation_participants as p')->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id')->where('c.state', 'reviewing')->whereNull('c.locked_at')->where('p.eligibility_state', 'eligible');
            if ($cycle !== null) {
                $candidateQuery->where('p.cycle_id', $cycle);
            }
            $candidates = $candidateQuery->orderByDesc('p.cycle_id')->orderBy('p.id')->limit(500)->get(['p.id', 'p.cycle_id', 'p.scope_snapshot', 'c.name as cycle_name'])->map(function ($p): array {
                $s = json_decode((string) $p->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
                $pin = DB::table('evaluation_results as r')->join('evaluation_participants as ep', 'ep.id', '=', 'r.participant_id')->where('ep.cycle_id', $p->cycle_id)->where('r.origin', 'native')->orderBy('r.id')->first(['r.rule_version_id', 'r.input_snapshot']);
                $workflow = $pin === null ? null : json_decode((string) $pin->input_snapshot, true, 512, JSON_THROW_ON_ERROR)['workflow_version_id'];

                return ['id' => (int) $p->id, 'cycle_id' => (int) $p->cycle_id, 'cycle_name' => $p->cycle_name, 'code' => $s['code'], 'full_name' => $s['full_name'], 'revision' => (int) DB::table('evaluation_results')->where('participant_id', $p->id)->max('revision'), 'pinned_rule' => $pin === null ? null : (int) $pin->rule_version_id, 'pinned_workflow' => $workflow];
            })->all();
            $rules = DB::table('scoring_rule_versions as v')->join('scoring_rules as r', 'r.id', '=', 'v.rule_id')->whereNotNull('v.published_at')->orderByDesc('v.id')->get(['v.id', 'v.revision', 'v.state', 'r.name']);
            $workflows = DB::table('workflow_versions as v')->join('workflow_templates as t', 't.id', '=', 'v.template_id')->whereIn('v.state', ['published', 'retired'])->whereNotNull('v.definition->approval_reference')->orderByDesc('v.id')->get(['v.id', 'v.revision', 'v.state', 't.name']);
        }

        return Inertia::render('Scoring/Index', ['results' => $rows, 'canManage' => $manage, 'cycleId' => $cycle, 'candidates' => $candidates, 'rules' => $rules, 'workflows' => $workflows]);
    }

    private function input(Request $request, bool $save): array
    {
        return $request->validate(['participant_id' => ['required', 'integer', 'min:1'], 'rule_version_id' => ['required', 'integer', 'min:1'], 'workflow_version_id' => ['required', 'integer', 'min:1'], 'knowledge_result_id' => ['nullable', 'integer', 'min:1'], 'revision' => [$save ? 'required' : 'nullable', 'integer', 'min:0'], 'reason' => [$save ? 'required' : 'nullable', 'string', 'max:1000']]);
    }

    public function preview(Request $request, ResultService $service): JsonResponse
    {
        $input = $this->input($request, false);

        return response()->json($service->preview($this->actor($request), (int) $input['participant_id'], $input));
    }

    public function calculate(Request $request, ResultService $service): RedirectResponse
    {
        $input = $this->input($request, true);
        $id = $service->calculate($this->actor($request), (int) $input['participant_id'], $input);

        return redirect('/scoring/results/'.$id)->with('status', 'Đã lưu phiên bản tổng hợp; chưa công bố.');
    }

    public function show(Request $request, int $result, AccessControl $access, ResultWorkflow $workflow): Response
    {
        $actor = $this->actor($request);
        $row = $this->query($actor, $access, null)->where('r.id', $result)->first(['r.*', 'p.employee_id', 'p.scope_snapshot', 'p.cycle_id', 'c.name as cycle_name', 'c.state as cycle_state']);
        abort_if($row === null, 404);
        $manage = $access->global($actor, 'scoring.manage');
        $snapshot = json_decode((string) $row->input_snapshot, true, 512, JSON_THROW_ON_ERROR);
        $values = json_decode((string) $row->intermediate_values, true, 512, JSON_THROW_ON_ERROR);
        $person = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
        $reviewScope = $access->employeeIds($actor, 'workflow.review');
        $review = $reviewScope === null || in_array((int) $row->employee_id, $reviewScope, true);
        $detail = $manage || $review;
        $flow = $detail ? $workflow->status($result) : [];
        $step = $flow['steps'][($flow['step'] ?? 0) - 1] ?? null;
        $used = collect($flow['actions'] ?? [])->contains(fn ($a) => (int) $a->actor_id === $actor);
        $notSelf = (int) $request->user()->employee_id !== (int) $row->employee_id;
        $canDecide = $detail && $notSelf && ! $used && $actor !== (int) $snapshot['creator_id'] && $row->state === 'draft' && $row->cycle_state === 'reviewing' && ($step === 'approve' ? $access->global($actor, 'workflow.approve') : ($step === 'review' && $review));
        $canPublish = $notSelf && $access->global($actor, 'scoring.publish') && $row->cycle_state === 'reviewing';

        return Inertia::render('Scoring/Show', [
            'result' => ['id' => (int) $row->id, 'participant_id' => (int) $row->participant_id, 'revision' => (int) $row->revision, 'rule_version_id' => (int) $row->rule_version_id, 'state' => $row->state, 'lock_version' => (int) $row->lock_version, 'final_score' => $values['final_score'], 'work_score' => $values['work_score'], 'rating_code' => $values['rating_code'], 'rating_label' => $values['rating_label'], 'missing' => $values['missing'], 'code' => $person['code'], 'full_name' => $person['full_name'], 'cycle_name' => $row->cycle_name, 'reason' => $detail ? $snapshot['reason'] : null],
            'sources' => $detail ? $snapshot['source'] : array_map(fn ($s) => array_intersect_key($s, array_flip(['state', 'score', 'maximum'])), $snapshot['source']), 'workflow' => $flow, 'canDecide' => $canDecide, 'canPublish' => $canPublish && $row->state === 'approved', 'canCancel' => $canPublish && in_array($row->state, ['incomplete', 'draft', 'approved'], true),
        ]);
    }

    public function decide(Request $request, int $result, ResultService $service): RedirectResponse
    {
        $input = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'decision' => ['required', 'in:approve,reject'], 'reason' => ['nullable', 'required_if:decision,reject', 'string', 'max:1000']]);
        $service->decide($this->actor($request), $result, $input);

        return redirect('/scoring/results/'.$result)->with('status', 'Đã ghi nhận quyết định.');
    }

    public function publish(Request $request, int $result, ResultService $service): RedirectResponse
    {
        $input = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']]);
        $service->publish($this->actor($request), $result, (int) $input['lock_version']);

        return redirect('/scoring/results/'.$result)->with('status', 'Đã công bố kết quả chính thức.');
    }

    public function cancel(Request $request, int $result, ResultService $service): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $service->cancel($this->actor($request), $result, $input['reason']);

        return redirect('/scoring/results/'.$result)->with('status', 'Đã hủy phiên bản, giữ lịch sử.');
    }

    private function csvCell(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@\t\r\n]/u', $value) === 1 ? "'".$value : $value;
    }

    public function export(Request $request, AccessControl $access, PublishedScoreSource $source, AuditWriter $audit): StreamedResponse
    {
        $actor = $this->actor($request);
        $input = $request->validate(['cycle_id' => ['required', 'integer', 'min:1']]);
        $rows = $this->query($actor, $access, (int) $input['cycle_id'], true)->orderBy('p.id')->limit(5001)->get(['p.id', 'p.scope_snapshot']);
        abort_if($rows->count() > 5000, 422, 'Export limit is 5000 rows.');
        // Materialize the canonical persisted result, never recalculate formulas in export.
        $data = [];
        foreach ($rows as $row) {
            $r = $source->result((int) $row->id);
            if ($r === null) {
                continue;
            }
            $s = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $data[] = array_map(fn ($v) => $this->csvCell((string) $v), [$s['code'], $s['full_name'], $r['revision'], $r['rule_version_id'], $r['work_score'], $r['final_score'], $r['rating_code'], $r['rating_label']]);
        }
        $audit->record($actor, 'scoring.export', 'cycle', (string) $input['cycle_id']);

        return response()->streamDownload(function () use ($data): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                return;
            }
            fputcsv($stream, ['employee_code', 'name', 'revision', 'rule_version_id', 'work_score', 'final_score', 'rating_code', 'rating_label'], ',', '"', '');
            foreach ($data as $row) {
                fputcsv($stream, $row, ',', '"', '');
            }
            fclose($stream);
        }, 'quiznext-published-results.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
