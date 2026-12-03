<?php

namespace App\Modules\Passport\Application;

use App\Modules\Notification\Contracts\Notify;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReminderService
{
    public function __construct(private PassportProgress $progress, private Notify $notify) {}

    public function run(): int
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $count = 0;
        foreach (DB::table('passport_periods')->where('state', 'active')->orderBy('id')->pluck('id') as $id) {
            $count += DB::transaction(function () use ($id): int {
                $period = DB::table('passport_periods')->where('id', $id)->lockForUpdate()->first();
                if ($period === null || $period->state !== 'active') {
                    return 0;
                }
                $policy = json_decode((string) $period->completion_policy, true, 512, JSON_THROW_ON_ERROR);
                $now = now('UTC');
                $end = Carbon::parse($period->ends_at, 'UTC');
                if ($policy['reminder_days'] === null || $now->greaterThanOrEqualTo($end) || $now->lessThan($end->copy()->subDays((int) $policy['reminder_days']))) {
                    return 0;
                }
                $employees = [];
                foreach ($this->progress->roster($period) as $ids) {
                    foreach ($ids as $employee) {
                        $employees[$employee] = true;
                    }
                }
                $count = 0;
                foreach (array_keys($employees) as $employee) {
                    if (DB::table('employees')->where('id', $employee)->where('employment_status', 'active')->exists() && ! $this->progress->summary($period, $employee)['complete']) {
                        $this->notify->employee($employee, 'passport_reminder', (string) $id);
                        $count++;
                    }
                }

                return $count;
            });
        }

        return $count;
    }
}
