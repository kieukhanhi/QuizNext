<?php

namespace App\Modules\Passport\Application;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Notification\Contracts\Notify;
use App\Modules\Organization\Contracts\EmployeeDirectory;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class PassportService
{
    public function __construct(private AccessControl $access, private EmployeeDirectory $directory, private Notify $notify, private AuditWriter $audit) {}

    public function canRead(int $actor, int $employee): bool
    {
        $scope = $this->access->employeeIds($actor, 'passport.read');

        return $scope === null || in_array($employee, $scope, true);
    }

    public function canReview(int $actor, int $employee, ?int $assigned): bool
    {
        if ((int) DB::table('users')->where('id', $actor)->value('employee_id') === $employee || ($assigned !== null && $assigned !== $actor)) {
            return false;
        }
        $scope = $this->access->employeeIds($actor, 'passport.review');

        return $scope === null || in_array($employee, $scope, true);
    }

    public function own(int $actor, int $employee): bool
    {
        $scope = $this->access->employeeIds($actor, 'passport.submit');

        return (int) DB::table('users')->where('id', $actor)->value('employee_id') === $employee && ($scope === null || in_array($employee, $scope, true));
    }

    public function task(int $id): stdClass
    {
        $row = DB::table('passport_period_tasks as t')->join('passport_task_versions as v', 'v.id', '=', 't.task_version_id')->where('t.id', $id)->first(['t.id', 't.period_id', 'v.name', 'v.assigned_admin_id', 'v.feedback_required', 'v.description', 'v.note']);
        abort_if($row === null, 404);

        return $row;
    }

    public function eligible(stdClass $period, int $task, int $employee): bool
    {
        $policy = json_decode((string) $period->completion_policy, true, 512, JSON_THROW_ON_ERROR);

        return in_array($employee, $policy['roster'][$task] ?? [], true);
    }

    public function lockPeriod(int $id): stdClass
    {
        $row = DB::table('passport_periods')->where('id', $id)->lockForUpdate()->first();
        abort_if($row === null, 404);

        return $row;
    }

    public function requireOpen(stdClass $period): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        abort_unless($period->state === 'active' && $now >= $period->starts_at && $now < $period->ends_at, 409, 'Period is not open.');
    }

    public function latest(int $task, int $employee): ?stdClass
    {
        return DB::table('passport_submissions')->where('period_task_id', $task)->where('employee_id', $employee)->orderByDesc('revision')->first();
    }

    public function save(int $actor, int $taskId, array $input): int
    {
        $employee = (int) DB::table('users')->where('id', $actor)->value('employee_id');
        abort_unless($employee > 0 && $this->own($actor, $employee), 403);

        return DB::transaction(function () use ($actor, $taskId, $input, $employee): int {
            $task = $this->task($taskId);
            $period = $this->lockPeriod((int) $task->period_id);
            $this->requireOpen($period);
            abort_unless($this->eligible($period, $taskId, $employee) && $this->directory->canAuthenticate($employee) && DB::table('employees')->where('id', $employee)->where('employment_status', 'active')->exists(), 403);
            $old = $this->latest($taskId, $employee);
            $revision = $old === null ? 0 : (int) $old->revision;
            if ($revision !== (int) $input['revision']) {
                throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi.']);
            }
            abort_unless($old === null || in_array($old->state, ['draft', 'rejected'], true), 409);
            $now = now('UTC');
            $date = $input['completed_on'] ?? null;
            if ($date !== null) {
                $zone = config('quiznext.business_timezone');
                $start = \Illuminate\Support\Carbon::parse($period->starts_at, 'UTC')->setTimezone($zone)->toDateString();
                $end = \Illuminate\Support\Carbon::parse($period->ends_at, 'UTC')->setTimezone($zone)->toDateString();
                if ($date < $start || $date > $end || $date > now($zone)->toDateString()) {
                    throw ValidationException::withMessages(['completed_on' => 'Ngày hoàn thành phải thuộc đợt và không ở tương lai.']);
                }
            }
            $data = ['task_name' => $input['task_name'], 'comment' => $input['comment'] ?? null, 'completed_on' => $date, 'updated_at' => $now];
            if ($old !== null && $old->state === 'draft') {
                // Each save creates a new revision; evidence is attached only to the current draft.
                $id = (int) DB::table('passport_submissions')->insertGetId([...$data, 'employee_id' => $employee, 'period_task_id' => $taskId, 'revision' => $revision + 1, 'state' => 'draft', 'origin' => 'native', 'created_at' => $now]);
                foreach (DB::table('passport_submission_files')->where('submission_id', $old->id)->pluck('file_id') as $file) {
                    DB::table('passport_submission_files')->insert(['submission_id' => $id, 'file_id' => $file, 'created_at' => $now, 'updated_at' => $now]);
                }
            } else {
                $id = (int) DB::table('passport_submissions')->insertGetId([...$data, 'employee_id' => $employee, 'period_task_id' => $taskId, 'revision' => $revision + 1, 'state' => 'draft', 'origin' => 'native', 'created_at' => $now]);
            }
            $this->audit->record($actor, 'passport.draft', 'passport_submission', (string) $id);

            return $id;
        });
    }

    public function lockedSubmission(int $id): array
    {
        $row = DB::table('passport_submissions')->where('id', $id)->where('origin', 'native')->first();
        abort_if($row === null, 404);
        $task = $this->task((int) $row->period_task_id);
        $period = $this->lockPeriod((int) $task->period_id);
        $latest = $this->latest((int) $row->period_task_id, (int) $row->employee_id);
        abort_unless($latest !== null && (int) $latest->id === $id, 409, 'Only the latest revision is mutable.');

        return [$latest, $task, $period];
    }

    public function requireDraft(int $actor, int $id): stdClass
    {
        [$row, $task, $period] = $this->lockedSubmission($id);
        abort_unless($this->own($actor, (int) $row->employee_id) && $this->eligible($period, (int) $task->id, (int) $row->employee_id) && DB::table('employees')->where('id', $row->employee_id)->where('employment_status', 'active')->exists(), 403);
        $this->requireOpen($period);
        abort_unless($row->state === 'draft', 409);

        return $row;
    }

    public function submit(int $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $row = $this->requireDraft($actor, $id);
            abort_if($row->completed_on === null || trim((string) $row->comment) === '', 422, 'Completion date and activity description are required.');
            $task = $this->task((int) $row->period_task_id);
            $now = now('UTC');
            DB::table('passport_submissions')->where('id', $id)->update(['state' => 'submitted', 'submitted_at' => $now, 'updated_at' => $now]);
            if ($task->assigned_admin_id !== null && $this->canReview((int) $task->assigned_admin_id, (int) $row->employee_id, (int) $task->assigned_admin_id)) {
                $this->notify->user((int) $task->assigned_admin_id, 'passport_submitted', (string) $id);
            }
            $this->audit->record($actor, 'passport.submit', 'passport_submission', (string) $id);
        });
    }

    public function decision(int $actor, int $id, string $decision, ?string $body): void
    {
        DB::transaction(function () use ($actor, $id, $decision, $body): void {
            [$row, $task, $period] = $this->lockedSubmission($id);
            abort_unless($this->canReview($actor, (int) $row->employee_id, $task->assigned_admin_id === null ? null : (int) $task->assigned_admin_id), 403);
            abort_unless($row->state === 'submitted' && in_array($period->state, ['active', 'closed'], true), 409);
            if (($decision === 'rejected' || $task->feedback_required) && trim((string) $body) === '') {
                throw ValidationException::withMessages(['body' => 'Cần ghi phản hồi hoặc lý do từ chối.']);
            }
            $now = now('UTC');
            if (trim((string) $body) !== '') {
                DB::table('passport_feedback')->insert(['submission_id' => $id, 'author_id' => $actor, 'body' => $body, 'posted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('passport_submissions')->where('id', $id)->update(['state' => $decision, 'updated_at' => $now]);
            $this->notify->employee((int) $row->employee_id, 'passport_'.$decision, (string) $id);
            $this->audit->record($actor, 'passport.'.$decision, 'passport_submission', (string) $id);
        });
    }

    public function feedback(int $actor, int $id, string $body): void
    {
        DB::transaction(function () use ($actor, $id, $body): void {
            [$row, $task, $period] = $this->lockedSubmission($id);
            $owner = $this->own($actor, (int) $row->employee_id);
            abort_unless($owner || $this->canReview($actor, (int) $row->employee_id, $task->assigned_admin_id === null ? null : (int) $task->assigned_admin_id), 403);
            abort_unless(in_array($period->state, ['active', 'closed'], true) && in_array($row->state, ['submitted', 'confirmed', 'rejected'], true), 409);
            $now = now('UTC');
            $feedback = DB::table('passport_feedback')->insertGetId(['submission_id' => $id, 'author_id' => $actor, 'body' => $body, 'posted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            if ($owner && $task->assigned_admin_id !== null && $this->canReview((int) $task->assigned_admin_id, (int) $row->employee_id, (int) $task->assigned_admin_id)) {
                $this->notify->user((int) $task->assigned_admin_id, 'passport_feedback', (string) $feedback);
            } elseif (! $owner) {
                $this->notify->employee((int) $row->employee_id, 'passport_feedback', (string) $feedback);
            }
            $this->audit->record($actor, 'passport.feedback', 'passport_submission', (string) $id);
        });
    }
}
