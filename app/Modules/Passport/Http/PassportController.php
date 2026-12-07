<?php

namespace App\Modules\Passport\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Passport\Application\PassportCatalog;
use App\Modules\Passport\Application\PassportProgress;
use App\Modules\Passport\Application\PassportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PassportController
{
    private function actor(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }

    public function catalog(Request $request, AccessControl $access): Response
    {
        abort_unless($access->global($this->actor($request), 'passport.manage'), 403);
        $tasks = DB::table('passport_task_versions as v')->join('passport_tasks as t', 't.id', '=', 'v.task_id')->orderByDesc('v.id')->limit(500)->get(['v.*', 't.code'])->map(fn ($v) => [...(array) $v, 'group_ids' => DB::table('passport_task_groups')->where('task_version_id', $v->id)->pluck('group_id')->map(fn ($id) => (int) $id)->all()]);
        $periods = DB::table('passport_periods')->orderByDesc('id')->paginate(20)->through(function ($p): array {
            $policy = json_decode((string) $p->completion_policy, true, 512, JSON_THROW_ON_ERROR);
            unset($policy['roster']);

            return [...(array) $p, 'completion_policy' => $policy];
        });

        return Inertia::render('Passport/Catalog', ['tasks' => $tasks, 'periods' => $periods, 'groups' => DB::table('employee_groups')->where('state', 'active')->orderBy('name')->get(['id', 'name']), 'reviewers' => DB::table('users')->where('state', 'active')->orderBy('login')->limit(500)->get(['id', 'login'])]);
    }

    public function task(Request $request, PassportCatalog $catalog, ?int $task = null): RedirectResponse
    {
        $input = $request->validate(['code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('passport_tasks', 'code')->ignore($task)], 'name' => ['required', 'string', 'max:255'], 'revision' => ['nullable', 'integer', 'min:1'], 'description' => ['nullable', 'string', 'max:10000'], 'note' => ['nullable', 'string', 'max:2000'], 'feedback_required' => ['required', 'boolean'], 'assigned_admin_id' => ['nullable', 'integer', 'min:1'], 'group_ids' => ['required', 'array', 'list', 'min:1', 'max:100'], 'group_ids.*' => ['required', 'integer', 'distinct', 'min:1'], 'confirmed' => ['accepted']]);
        $catalog->task($this->actor($request), $input, $task);

        return redirect('/passport/catalog')->with('status', 'Đã công bố phiên bản nhiệm vụ.');
    }

    public function period(Request $request, PassportCatalog $catalog): RedirectResponse
    {
        $input = $request->validate(['year' => ['required', 'integer', 'between:2000,2100'], 'period_no' => ['required', 'integer', 'between:1,100', Rule::unique('passport_periods', 'period_no')->where('year', $request->input('year'))], 'name' => ['required', 'string', 'max:255'], 'starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'], 'minimum_confirmed' => ['required', 'integer', 'between:1,100'], 'reminder_days' => ['present', 'nullable', 'integer', 'between:1,90'], 'approval_reference' => ['required', 'string', 'max:1000'], 'task_version_ids' => ['required', 'array', 'list', 'min:1', 'max:100'], 'task_version_ids.*' => ['required', 'integer', 'distinct', 'min:1']]);
        $catalog->period($this->actor($request), $input);

        return redirect('/passport/catalog')->with('status', 'Đã tạo đợt nháp.');
    }

    public function transition(Request $request, int $period, PassportCatalog $catalog): RedirectResponse
    {
        $input = $request->validate(['state' => ['required', 'in:active,closed,archived'], 'confirmed' => ['accepted']]);
        $catalog->transition($this->actor($request), $period, $input['state']);

        return redirect('/passport/catalog')->with('status', 'Đã chuyển trạng thái đợt.');
    }

    public function index(Request $request, AccessControl $access, PassportService $service, PassportProgress $progress): Response
    {
        $actor = $this->actor($request);
        $scope = $access->employeeIds($actor, 'passport.read');
        abort_if($scope === [], 403);
        $input = $request->validate(['period_id' => ['nullable', 'integer', 'min:1'], 'employee_id' => ['nullable', 'integer', 'min:1']]);
        $employee = isset($input['employee_id']) ? (int) $input['employee_id'] : (int) $request->user()->employee_id;
        if ($employee > 0 && ! $service->canRead($actor, $employee)) {
            abort_if(isset($input['employee_id']), 404);
            $employee = 0;
        }
        $q = DB::table('employees')->orderBy('code');
        if ($scope !== null) {
            $q->whereIn('id', $scope);
        }
        $people = $q->limit(500)->get(['id', 'code', 'full_name']);
        $periodQuery = DB::table('passport_periods')->whereIn('state', ['active', 'closed', 'archived'])->orderByDesc('id');
        $periods = $periodQuery->limit(100)->get()->filter(fn ($p) => $employee === 0 || $progress->summary($p, $employee)['task_ids'] !== [])->values();
        $period = isset($input['period_id']) ? $periods->firstWhere('id', (int) $input['period_id']) : $periods->first();
        $summary = $period !== null && $employee > 0 ? $progress->summary($period, $employee) : null;
        $tasks = [];
        foreach ($summary['task_ids'] ?? [] as $id) {
            $task = $service->task($id);
            $latest = $service->latest($id, $employee);
            $tasks[] = ['id' => $id, 'name' => $task->name, 'description' => $task->description, 'note' => $task->note, 'submission' => $latest === null ? null : ['id' => (int) $latest->id, 'revision' => (int) $latest->revision, 'state' => $latest->state, 'task_name' => $latest->task_name, 'comment' => $latest->comment, 'completed_on' => $latest->completed_on]];
        }
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        return Inertia::render('Passport/Index', ['people' => $people, 'employeeId' => $employee ?: null, 'periods' => $periods->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->name, 'year' => $p->year, 'period_no' => $p->period_no, 'state' => $p->state, 'ends_at' => $p->ends_at]), 'periodId' => $period === null ? null : (int) $period->id, 'summary' => $summary, 'tasks' => $tasks, 'canSubmit' => $employee > 0 && $period !== null && $period->state === 'active' && $now >= $period->starts_at && $now < $period->ends_at && $service->own($actor, $employee), 'canManage' => $access->global($actor, 'passport.manage')]);
    }

    public function save(Request $request, int $task, PassportService $service): RedirectResponse
    {
        $input = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'task_name' => ['required', 'string', 'max:255'], 'comment' => ['nullable', 'string', 'max:10000'], 'completed_on' => ['nullable', 'date_format:Y-m-d']]);
        $id = $service->save($this->actor($request), $task, $input);

        return redirect('/passport/submissions/'.$id)->with('status', 'Đã lưu bản nháp.');
    }

    public function show(Request $request, int $submission, PassportService $service): Response
    {
        $actor = $this->actor($request);
        $row = DB::table('passport_submissions')->where('id', $submission)->where('origin', 'native')->first();
        abort_if($row === null || ! $service->canRead($actor, (int) $row->employee_id), 404);
        $task = $service->task((int) $row->period_task_id);
        $period = DB::table('passport_periods')->where('id', $task->period_id)->first();
        abort_if($period === null, 404);
        $latest = $service->latest((int) $row->period_task_id, (int) $row->employee_id);
        $current = $latest !== null && (int) $latest->id === $submission;
        $owner = $service->own($actor, (int) $row->employee_id);
        $review = $service->canReview($actor, (int) $row->employee_id, $task->assigned_admin_id === null ? null : (int) $task->assigned_admin_id);
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $open = $period->state === 'active' && $now >= $period->starts_at && $now < $period->ends_at;
        $reviewing = in_array($period->state, ['active', 'closed'], true);

        return Inertia::render('Passport/Show', ['submission' => $row, 'task' => $task, 'period' => ['id' => $period->id, 'name' => $period->name], 'employee' => DB::table('employees')->where('id', $row->employee_id)->first(['code', 'full_name']), 'history' => DB::table('passport_submissions')->where('employee_id', $row->employee_id)->where('period_task_id', $row->period_task_id)->orderByDesc('revision')->get(['id', 'revision', 'state']), 'feedback' => DB::table('passport_feedback')->where('submission_id', $submission)->orderBy('id')->get(['id', 'body', 'posted_at']), 'files' => DB::table('passport_submission_files as f')->join('stored_files as s', 's.id', '=', 'f.file_id')->where('f.submission_id', $submission)->where('s.state', 'ready')->get(['s.id', 's.original_name']), 'canSubmit' => $current && $owner && $open && $row->state === 'draft', 'canReview' => $current && $review && $reviewing && $row->state === 'submitted', 'canFeedback' => $current && ($owner || $review) && $reviewing && in_array($row->state, ['submitted', 'confirmed', 'rejected'], true)]);
    }

    public function submit(Request $request, int $submission, PassportService $service): RedirectResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        $service->submit($this->actor($request), $submission);

        return redirect('/passport/submissions/'.$submission)->with('status', 'Đã gửi hoạt động.');
    }

    public function decide(Request $request, int $submission, PassportService $service): RedirectResponse
    {
        $input = $request->validate(['decision' => ['required', 'in:confirmed,rejected'], 'body' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000']]);
        $service->decision($this->actor($request), $submission, $input['decision'], $input['body'] ?? null);

        return redirect('/passport/submissions/'.$submission)->with('status', 'Đã ghi nhận quyết định.');
    }

    public function feedback(Request $request, int $submission, PassportService $service): RedirectResponse
    {
        $input = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $service->feedback($this->actor($request), $submission, $input['body']);

        return redirect('/passport/submissions/'.$submission)->with('status', 'Đã lưu phản hồi.');
    }
}
