<?php

namespace App\Modules\Workflow\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Workflow\Application\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class WorkflowController
{
    private function actor(Request $request, AccessControl $access): int
    {
        $id = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($id, 'workflow.manage'), 403);

        return $id;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $actor = $this->actor($request, $access);
        $versions = DB::table('workflow_versions as v')->join('workflow_templates as t', 't.id', '=', 'v.template_id')->orderByDesc('v.id')->paginate(20, ['v.id', 'v.template_id', 'v.revision', 'v.state', 'v.definition', 't.code', 't.name'])->through(function ($row) use ($actor): array {
            $definition = json_decode((string) $row->definition, true, 512, JSON_THROW_ON_ERROR);

            return ['id' => (int) $row->id, 'template_id' => (int) $row->template_id, 'revision' => (int) $row->revision, 'state' => $row->state, 'code' => $row->code, 'name' => $row->name, 'steps' => $definition['steps'], 'approval_reference' => $definition['approval_reference'], 'can_publish' => $row->state === 'draft' && $actor !== (int) $definition['author_id'], 'latest' => (int) DB::table('workflow_versions')->where('template_id', $row->template_id)->max('revision') === (int) $row->revision];
        });

        return Inertia::render('Scoring/Workflows', ['versions' => $versions]);
    }

    public function draft(Request $request, AccessControl $access, WorkflowService $service, ?int $template = null): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate(['code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('workflow_templates', 'code')->ignore($template)], 'name' => ['required', 'string', 'max:255'], 'revision' => ['nullable', 'integer', 'min:1'], 'steps' => ['required', 'array', 'list', 'min:1', 'max:3'], 'steps.*' => ['required', 'in:review,approve']]);
        $service->draft($actor, $input, $template);

        return redirect('/scoring/workflows')->with('status', 'Đã lưu luồng duyệt nháp.');
    }

    public function publish(Request $request, int $version, AccessControl $access, WorkflowService $service): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate(['approval_reference' => ['required', 'string', 'max:1000'], 'confirmed' => ['accepted']]);
        $service->publish($actor, $version, $input['approval_reference']);

        return redirect('/scoring/workflows')->with('status', 'Đã công bố luồng duyệt.');
    }
}
