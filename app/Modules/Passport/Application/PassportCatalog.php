<?php

namespace App\Modules\Passport\Application;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Notification\Contracts\Notify;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PassportCatalog
{
    public function __construct(private AccessControl $access, private AuditWriter $audit, private Notify $notify) {}

    public function task(int $actor, array $input, ?int $task = null): int
    {
        abort_unless($this->access->global($actor, 'passport.manage'), 403);

        return DB::transaction(function () use ($actor, $input, $task): int {
            $now = now('UTC');
            $revision = 1;
            if ($task === null) {
                $task = (int) DB::table('passport_tasks')->insertGetId(['code' => $input['code'], 'name' => $input['name'], 'state' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            } else {
                abort_unless(DB::table('passport_tasks')->where('id', $task)->lockForUpdate()->first() !== null, 404);
                $last = (int) DB::table('passport_task_versions')->where('task_id', $task)->max('revision');
                if ($last !== (int) ($input['revision'] ?? 0)) {
                    throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi.']);
                }
                $revision = $last + 1;
                DB::table('passport_task_versions')->where('task_id', $task)->where('state', 'published')->update(['state' => 'retired', 'updated_at' => $now]);
                DB::table('passport_tasks')->where('id', $task)->update(['name' => $input['name'], 'updated_at' => $now]);
            }
            $admin = isset($input['assigned_admin_id']) ? (int) $input['assigned_admin_id'] : null;
            if ($admin !== null) {
                abort_unless($this->access->global($admin, 'passport.review'), 422, 'Assigned reviewer must have global review permission.');
            }
            $version = (int) DB::table('passport_task_versions')->insertGetId(['task_id' => $task, 'revision' => $revision, 'name' => $input['name'], 'description' => $input['description'] ?? null, 'note' => $input['note'] ?? null, 'feedback_required' => $input['feedback_required'], 'assigned_admin_id' => $admin, 'state' => 'published', 'created_at' => $now, 'updated_at' => $now]);
            foreach ($input['group_ids'] as $group) {
                abort_unless(DB::table('employee_groups')->where('id', $group)->where('state', 'active')->exists(), 422);
                DB::table('passport_task_groups')->insert(['task_version_id' => $version, 'group_id' => $group, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->audit->record($actor, 'passport.task_publish', 'passport_task_version', (string) $version);

            return $version;
        });
    }

    public function period(int $actor, array $input): int
    {
        abort_unless($this->access->global($actor, 'passport.manage'), 403);
        $zone = config('quiznext.business_timezone');
        $start = Carbon::createFromFormat('Y-m-d\TH:i', $input['starts_at'], $zone)->utc();
        $end = Carbon::createFromFormat('Y-m-d\TH:i', $input['ends_at'], $zone)->utc();
        abort_unless($end->greaterThan($start), 422);

        return DB::transaction(function () use ($actor, $input, $start, $end): int {
            $now = now('UTC');
            $policy = ['minimum_confirmed' => (int) $input['minimum_confirmed'], 'reminder_days' => $input['reminder_days'] === null ? null : (int) $input['reminder_days'], 'approval_reference' => $input['approval_reference'], 'roster' => []];
            $id = (int) DB::table('passport_periods')->insertGetId(['year' => $input['year'], 'period_no' => $input['period_no'], 'name' => $input['name'], 'starts_at' => $start, 'ends_at' => $end, 'completion_policy' => json_encode($policy, JSON_THROW_ON_ERROR), 'state' => 'draft', 'created_at' => $now, 'updated_at' => $now]);
            $seen = [];
            foreach ($input['task_version_ids'] as $version) {
                $row = DB::table('passport_task_versions')->where('id', $version)->where('state', 'published')->first();
                abort_unless($row !== null && ! isset($seen[$row->task_id]), 422, 'Choose one published version per task.');
                $seen[$row->task_id] = true;
                DB::table('passport_period_tasks')->insert(['period_id' => $id, 'task_version_id' => $version, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->audit->record($actor, 'passport.period_create', 'passport_period', (string) $id);

            return $id;
        });
    }

    public function transition(int $actor, int $id, string $target): void
    {
        abort_unless($this->access->global($actor, 'passport.manage'), 403);
        DB::transaction(function () use ($actor, $id, $target): void {
            $row = DB::table('passport_periods')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_unless((['draft' => 'active', 'active' => 'closed', 'closed' => 'archived'][$row->state] ?? null) === $target, 409);
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $data = ['state' => $target, 'updated_at' => $now];
            if ($target === 'active') {
                abort_unless($now >= $row->starts_at && $now < $row->ends_at, 409);
                $policy = json_decode((string) $row->completion_policy, true, 512, JSON_THROW_ON_ERROR);
                $roster = [];
                $seenTasks = [];
                $counts = [];
                foreach (DB::table('passport_period_tasks')->where('period_id', $id)->get() as $task) {
                    $version = DB::table('passport_task_versions')->where('id', $task->task_version_id)->first();
                    abort_unless($version !== null && ! isset($seenTasks[$version->task_id]), 409);
                    $seenTasks[$version->task_id] = true;
                    $groups = DB::table('passport_task_groups')->where('task_version_id', $task->task_version_id)->pluck('group_id');
                    $ids = DB::table('employees as e')->join('employee_groups as g', 'g.id', '=', 'e.group_id')->whereIn('e.group_id', $groups)->where('g.state', 'active')->where('e.employment_status', 'active')->orderBy('e.id')->limit(1001)->pluck('e.id')->map(fn ($v) => (int) $v)->all();
                    abort_if(count($ids) > 1000, 422, 'Roster limit 1000 per task.');
                    $roster[$task->id] = $ids;
                    foreach ($ids as $employee) {
                        $counts[$employee] = ($counts[$employee] ?? 0) + 1;
                    }
                }
                if ($counts === [] || count($counts) > 1000 || min($counts) < $policy['minimum_confirmed']) {
                    throw ValidationException::withMessages(['state' => 'Không có đối tượng hoặc số nhiệm vụ khả dụng thấp hơn ngưỡng hoàn thành.']);
                }
                $policy['roster'] = $roster;
                $data['completion_policy'] = json_encode($policy, JSON_THROW_ON_ERROR);
                foreach (array_keys($counts) as $employee) {
                    $this->notify->employee($employee, 'passport_open', (string) $id);
                }
            } elseif ($target === 'closed') {
                abort_unless($now >= $row->ends_at, 409);
            } elseif (DB::table('passport_submissions as s')->join('passport_period_tasks as t', 't.id', '=', 's.period_task_id')->where('t.period_id', $id)->where('s.state', 'submitted')->exists()) {
                throw ValidationException::withMessages(['state' => 'Còn hoạt động chờ duyệt.']);
            }
            DB::table('passport_periods')->where('id', $id)->update($data);
            $this->audit->record($actor, 'passport.period_'.$target, 'passport_period', (string) $id);
        });
    }
}
