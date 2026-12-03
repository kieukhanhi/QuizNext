<?php

namespace App\Modules\Assessment\Http;

use App\Modules\Assessment\Application\AssessmentService;
use App\Modules\Assessment\Application\TemplateService;
use App\Modules\Evaluation\Contracts\AssessmentEligibility;
use App\Modules\Identity\Contracts\AccessControl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AssessmentController
{
    private function actor(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }

    private function manage(Request $request, AccessControl $access): int
    {
        $actor = $this->actor($request);
        abort_unless($access->global($actor, 'assessment.manage'), 403);

        return $actor;
    }

    public function templates(Request $request, AccessControl $access): Response
    {
        $this->manage($request, $access);
        $templates = DB::table('assessment_templates as t')->join('assessment_template_versions as v', 'v.template_id', '=', 't.id')
            ->whereRaw('v.revision = (select max(revision) from assessment_template_versions where template_id = t.id)')
            ->orderByDesc('t.id')->paginate(20, ['t.id', 't.code', 't.name', 'v.id as version_id', 'v.revision', 'v.state'])
            ->through(fn ($row) => [...(array) $row, 'criteria' => DB::table('assessment_criteria')->where('template_version_id', $row->version_id)->orderBy('ordinal')->get(['prompt', 'scale', 'weight', 'max_points'])->map(fn ($c) => ['prompt' => $c->prompt, 'scale' => json_decode((string) $c->scale, true, 512, JSON_THROW_ON_ERROR), 'weight' => (int) $c->weight, 'max_points' => (int) $c->max_points]), 'history' => DB::table('assessment_template_versions')->where('template_id', $row->id)->orderByDesc('revision')->get(['revision', 'state', 'published_at'])]);

        return Inertia::render('Assessment/Templates', ['templates' => $templates]);
    }

    public function publish(Request $request, AccessControl $access, TemplateService $service, ?int $template = null): RedirectResponse
    {
        $actor = $this->manage($request, $access);
        $input = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('assessment_templates', 'code')->ignore($template)],
            'name' => ['required', 'string', 'max:255'],
            'revision' => ['nullable', 'integer', 'min:1'],
            'criteria' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'criteria.*' => ['required', 'array:prompt,weight,scale'],
            'criteria.*.prompt' => ['required', 'string', 'max:2000'],
            'criteria.*.weight' => ['required', 'integer', 'min:1', 'max:100'],
            'criteria.*.scale' => ['required', 'array', 'list', 'min:2', 'max:10'],
            'criteria.*.scale.*' => ['required', 'array:value,label'],
            'criteria.*.scale.*.value' => ['required', 'integer', 'min:0', 'max:1000'],
            'criteria.*.scale.*.label' => ['required', 'string', 'max:150'],
            'confirmed' => ['accepted'],
        ]);
        $service->publish($actor, $input, $template);

        return redirect('/assessment/templates')->with('status', 'Đã công bố phiên bản bộ tiêu chí.');
    }

    public function index(Request $request, AccessControl $access, AssessmentEligibility $eligibility): Response
    {
        $actor = $this->actor($request);
        $scope = $access->employeeIds($actor, 'assessment.read');
        abort_if($scope === [], 403);
        $manage = $access->global($actor, 'assessment.manage');
        $review = $access->employeeIds($actor, 'assessment.review');
        $input = $request->validate(['cycle_id' => ['nullable', 'integer', 'min:1']]);
        $cycle = isset($input['cycle_id']) ? (int) $input['cycle_id'] : null;
        $q = DB::table('assessments as a')->join('evaluation_participants as p', 'p.id', '=', 'a.participant_id')
            ->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id')->where('a.origin', 'native');
        if ($scope !== null) {
            $q->whereIn('p.employee_id', $scope);
        }
        if ($cycle !== null) {
            $q->where('p.cycle_id', $cycle);
        }
        if (! $manage) {
            $q->where(function ($sub) use ($actor, $review): void {
                $sub->where('a.state', 'approved');
                if ($review !== []) {
                    $sub->orWhere(function ($assigned) use ($actor, $review): void {
                        $assigned->where('a.reviewer_id', $actor);
                        if ($review !== null) {
                            $assigned->whereIn('p.employee_id', $review);
                        }
                    });
                }
            });
        }
        $rows = $q->orderByDesc('a.id')->paginate(25, ['a.id', 'a.participant_id', 'a.template_version_id', 'a.revision', 'a.reviewer_id', 'a.state', 'a.score', 'p.scope_snapshot', 'c.name as cycle_name'])->withQueryString()->through(function ($row): array {
            $s = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);

            return ['id' => (int) $row->id, 'participant_id' => (int) $row->participant_id, 'template_version_id' => (int) $row->template_version_id, 'revision' => (int) $row->revision, 'reviewer_id' => $row->reviewer_id, 'state' => $row->state, 'score' => $row->score, 'code' => $s['code'], 'full_name' => $s['full_name'], 'cycle_name' => $row->cycle_name];
        });
        $templates = $manage ? DB::table('assessment_template_versions as v')->join('assessment_templates as t', 't.id', '=', 'v.template_id')->whereNotNull('v.published_at')->orderByDesc('v.id')->limit(500)->get(['v.id', 't.name', 'v.revision', 'v.state']) : [];
        $reviewers = $manage ? DB::table('users')->where('state', 'active')->where('password_reset_required', false)->orderBy('login')->limit(500)->get(['id', 'login']) : [];

        return Inertia::render('Assessment/Index', ['assessments' => $rows, 'canManage' => $manage, 'candidates' => $manage ? $eligibility->candidates('attitude', null, $cycle) : [], 'templates' => $templates, 'reviewers' => $reviewers, 'cycleId' => $cycle]);
    }

    public function assign(Request $request, AccessControl $access, AssessmentService $service): RedirectResponse
    {
        $actor = $this->manage($request, $access);
        $input = $request->validate(['participant_id' => ['required', 'integer', 'min:1'], 'template_version_id' => ['required', 'integer', 'min:1'], 'reviewer_id' => ['required', 'integer', 'min:1']]);
        $id = $service->assign($actor, (int) $input['participant_id'], (int) $input['template_version_id'], (int) $input['reviewer_id']);

        return redirect('/assessment/'.$id)->with('status', 'Đã phân công đánh giá.');
    }

    public function show(Request $request, int $assessment, AccessControl $access): Response
    {
        $actor = $this->actor($request);
        $row = DB::table('assessments as a')->join('evaluation_participants as p', 'p.id', '=', 'a.participant_id')->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id')->where('a.id', $assessment)->where('a.origin', 'native')->first(['a.*', 'p.employee_id', 'p.scope_snapshot', 'c.name as cycle_name', 'c.state as cycle_state']);
        abort_if($row === null, 404);
        $scope = $access->employeeIds($actor, 'assessment.read');
        abort_unless($scope === null || in_array((int) $row->employee_id, $scope, true), 404);
        $manage = $access->global($actor, 'assessment.manage');
        $review = $access->employeeIds($actor, 'assessment.review');
        $assigned = (int) $row->reviewer_id === $actor && ($review === null || in_array((int) $row->employee_id, $review, true));
        abort_unless($manage || $assigned || $row->state === 'approved', 404);
        $snapshot = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
        $detail = $manage || $assigned;
        $criteria = DB::table('assessment_answers as a')->join('assessment_criteria as c', 'c.id', '=', 'a.criterion_id')->where('a.assessment_id', $assessment)->orderBy('a.ordinal');
        $maximum = (int) (clone $criteria)->sum('c.max_points');
        $answers = $detail ? $criteria->get(['a.id', 'a.ordinal', 'a.prompt_snapshot', 'a.points', 'a.comment', 'c.scale', 'c.weight', 'c.max_points'])->map(fn ($a) => ['id' => (int) $a->id, 'ordinal' => (int) $a->ordinal, 'prompt' => $a->prompt_snapshot, 'value' => $a->points === null ? null : (int) $a->points / (int) $a->weight, 'comment' => $a->comment, 'scale' => json_decode((string) $a->scale, true, 512, JSON_THROW_ON_ERROR), 'weight' => (int) $a->weight, 'max_points' => (int) $a->max_points]) : [];

        return Inertia::render('Assessment/Show', [
            'assessment' => ['id' => (int) $row->id, 'revision' => (int) $row->revision, 'state' => $row->state, 'score' => $row->score, 'lock_version' => (int) $row->lock_version, 'code' => $snapshot['code'], 'full_name' => $snapshot['full_name'], 'cycle_name' => $row->cycle_name, 'reviewer_comment' => $detail ? $row->reviewer_comment : null, 'approver_comment' => $detail ? $row->approver_comment : null, 'rejection_reason' => $detail ? $row->rejection_reason : null],
            'answers' => $answers, 'maximum' => $maximum,
            'canReview' => $assigned && $row->state === 'draft' && $row->cycle_state === 'active',
            'canApprove' => $access->global($actor, 'assessment.approve') && (int) $row->reviewer_id !== $actor && (int) $request->user()->employee_id !== (int) $row->employee_id && ($row->state === 'submitted' || ($row->state === 'draft' && $row->cycle_state === 'reviewing')) && in_array($row->cycle_state, ['active', 'reviewing'], true),
        ]);
    }

    public function save(Request $request, int $assessment, AssessmentService $service): RedirectResponse
    {
        $input = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
            'answers' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'answers.*' => ['required', 'array:id,value,comment'],
            'answers.*.id' => ['required', 'integer', 'distinct', 'min:1'],
            'answers.*.value' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'answers.*.comment' => ['nullable', 'string', 'max:1000'],
            'reviewer_comment' => ['nullable', 'string', 'max:2000'],
            'submit_review' => ['required', 'boolean'],
        ]);
        $service->save($this->actor($request), $assessment, $input);

        return redirect('/assessment/'.$assessment)->with('status', $input['submit_review'] ? 'Đã gửi đánh giá.' : 'Đã lưu nháp.');
    }

    public function decide(Request $request, int $assessment, AssessmentService $service): RedirectResponse
    {
        $input = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'decision' => ['required', 'in:approved,rejected'], 'comment' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000']]);
        $service->decide($this->actor($request), $assessment, $input);

        return redirect('/assessment/'.$assessment)->with('status', 'Đã ghi nhận quyết định.');
    }
}
