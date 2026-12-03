<?php

namespace App\Modules\Assessment\Application;

use App\Modules\Evaluation\Contracts\AssessmentEligibility;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Organization\Contracts\EmployeeDirectory;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class AssessmentService
{
    public function __construct(private AssessmentEligibility $eligibility, private AccessControl $access, private EmployeeDirectory $directory, private AuditWriter $audit) {}

    private function permittedReviewer(int $reviewer, int $employee): void
    {
        $user = DB::table('users')->where('id', $reviewer)->where('state', 'active')->where('password_reset_required', false)->first(['employee_id']);
        abort_unless($user !== null && (int) $user->employee_id !== $employee, 403);
        abort_unless($user->employee_id === null || $this->directory->canAuthenticate((int) $user->employee_id), 403);
        $ids = $this->access->employeeIds($reviewer, 'assessment.review');
        abort_unless($ids === null || in_array($employee, $ids, true), 403);
    }

    private function latest(int $participant): ?stdClass
    {
        return DB::table('assessments')->where('participant_id', $participant)->orderByDesc('revision')->lockForUpdate()->first();
    }

    public function assign(int $actor, int $participant, int $template, int $reviewer): int
    {
        abort_unless($this->access->global($actor, 'assessment.manage'), 403);

        return DB::transaction(function () use ($actor, $participant, $template, $reviewer): int {
            $context = $this->eligibility->requireParticipant($participant, 'attitude');
            $this->permittedReviewer($reviewer, (int) $context['employee_id']);
            $old = $this->latest($participant);
            abort_unless($old === null || $old->state === 'rejected', 409, 'An active or approved assessment already exists.');
            $version = DB::table('assessment_template_versions as v')->join('assessment_templates as t', 't.id', '=', 'v.template_id')->where('v.id', $template)->where('v.state', 'published')->where('t.state', 'active')->first(['v.id']);
            // A rejected revision must reuse its original criteria, even if retired.
            if ($old !== null) {
                abort_unless((int) $old->template_version_id === $template, 409, 'Retry must keep the original template.');
            } else {
                abort_if($version === null, 409);
            }
            $criteria = DB::table('assessment_criteria')->where('template_version_id', $template)->orderBy('ordinal')->get();
            abort_if($criteria->isEmpty(), 409);
            $now = now('UTC');
            $id = (int) DB::table('assessments')->insertGetId(['participant_id' => $participant, 'template_version_id' => $template, 'revision' => $old === null ? 1 : (int) $old->revision + 1, 'reviewer_id' => $reviewer, 'state' => 'draft', 'origin' => 'native', 'lock_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($criteria as $criterion) {
                DB::table('assessment_answers')->insert(['assessment_id' => $id, 'template_version_id' => $template, 'criterion_id' => $criterion->id, 'ordinal' => $criterion->ordinal, 'prompt_snapshot' => $criterion->prompt, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->audit->record($actor, 'assessment.assign', 'assessment', (string) $id);

            return $id;
        });
    }

    public function save(int $actor, int $assessment, array $input): void
    {
        DB::transaction(function () use ($actor, $assessment, $input): void {
            $row = DB::table('assessments')->where('id', $assessment)->where('origin', 'native')->first();
            abort_if($row === null, 404);
            abort_unless((int) $row->reviewer_id === $actor, 403);
            $context = $this->eligibility->requireParticipant((int) $row->participant_id, 'attitude');
            $this->permittedReviewer($actor, (int) $context['employee_id']);
            $row = $this->latest((int) $row->participant_id);
            abort_unless($row !== null && (int) $row->id === $assessment && $row->state === 'draft', 409);
            if ((int) $row->lock_version !== (int) $input['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => 'Dữ liệu đã thay đổi, hãy tải lại.']);
            }
            $criteria = DB::table('assessment_answers as a')->join('assessment_criteria as c', 'c.id', '=', 'a.criterion_id')->where('a.assessment_id', $assessment)->get(['a.id', 'c.scale', 'c.weight', 'c.max_points'])->keyBy('id');
            if (count($input['answers']) !== $criteria->count()) {
                throw ValidationException::withMessages(['answers' => 'Phải gửi đủ danh sách tiêu chí.']);
            }
            $score = 0;
            $complete = true;
            $seen = [];
            $now = now('UTC');
            foreach ($input['answers'] as $answer) {
                $id = (int) $answer['id'];
                $criterion = $criteria->get($id);
                if ($criterion === null || isset($seen[$id])) {
                    throw ValidationException::withMessages(['answers' => 'Tiêu chí không thuộc biểu mẫu hoặc bị trùng.']);
                }
                $seen[$id] = true;
                $value = $answer['value'] ?? null;
                $scale = json_decode((string) $criterion->scale, true, 512, JSON_THROW_ON_ERROR);
                $points = null;
                if ($value === null) {
                    $complete = false;
                } else {
                    if (! in_array((int) $value, array_column($scale, 'value'), true)) {
                        throw ValidationException::withMessages(['answers' => 'Điểm không thuộc thang điểm đã công bố.']);
                    }
                    $points = (int) $value * (int) $criterion->weight;
                    $score += $points;
                }
                DB::table('assessment_answers')->where('id', $id)->update(['points' => $points, 'comment' => $answer['comment'] ?? null, 'updated_at' => $now]);
            }
            $submit = (bool) $input['submit_review'];
            if ($submit && ! $complete) {
                throw ValidationException::withMessages(['answers' => 'Hoàn thành mọi tiêu chí trước khi gửi.']);
            }
            DB::table('assessments')->where('id', $assessment)->update(['state' => $submit ? 'submitted' : 'draft', 'score' => $complete ? $score : null, 'reviewer_comment' => $input['reviewer_comment'] ?? null, 'submitted_at' => $submit ? $now : null, 'lock_version' => (int) $row->lock_version + 1, 'updated_at' => $now]);
            $this->audit->record($actor, $submit ? 'assessment.submit' : 'assessment.save', 'assessment', (string) $assessment);
        });
    }

    public function decide(int $actor, int $assessment, array $input): void
    {
        abort_unless($this->access->global($actor, 'assessment.approve'), 403);
        DB::transaction(function () use ($actor, $assessment, $input): void {
            $row = DB::table('assessments')->where('id', $assessment)->where('origin', 'native')->first();
            abort_if($row === null, 404);
            $context = $this->eligibility->requireParticipant((int) $row->participant_id, 'attitude', true);
            $actorEmployee = DB::table('users')->where('id', $actor)->value('employee_id');
            abort_unless($actor !== (int) $row->reviewer_id && (int) $actorEmployee !== (int) $context['employee_id'], 403);
            $row = $this->latest((int) $row->participant_id);
            abort_unless($row !== null && (int) $row->id === $assessment && ($row->state === 'submitted' || ($row->state === 'draft' && $input['decision'] === 'rejected' && now('UTC')->format('Y-m-d H:i:s.u') >= $context['window']['ends_at'])), 409);
            if ((int) $row->lock_version !== (int) $input['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => 'Dữ liệu đã thay đổi, hãy tải lại.']);
            }
            $now = now('UTC');
            $approved = $input['decision'] === 'approved';
            DB::table('assessments')->where('id', $assessment)->update(['state' => $input['decision'], 'decided_at' => $now, 'approver_comment' => $approved ? ($input['comment'] ?? null) : null, 'rejection_reason' => $approved ? null : $input['comment'], 'lock_version' => (int) $row->lock_version + 1, 'updated_at' => $now]);
            $this->audit->record($actor, 'assessment.'.$input['decision'], 'assessment', (string) $assessment);
        });
    }
}
