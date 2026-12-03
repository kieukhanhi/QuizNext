<?php

namespace App\Modules\Passport\Application;

use Illuminate\Support\Facades\DB;
use stdClass;

final class PassportProgress
{
    public function roster(stdClass $period): array
    {
        $policy = json_decode((string) $period->completion_policy, true, 512, JSON_THROW_ON_ERROR);

        return $policy['roster'] ?? [];
    }

    public function summary(stdClass $period, int $employee): array
    {
        $policy = json_decode((string) $period->completion_policy, true, 512, JSON_THROW_ON_ERROR);
        $tasks = [];
        foreach ($this->roster($period) as $task => $employees) {
            if (in_array($employee, $employees, true)) {
                $tasks[] = (int) $task;
            }
        }
        $confirmed = DB::table('passport_submissions')->where('employee_id', $employee)->whereIn('period_task_id', $tasks)->where('state', 'confirmed')->where('origin', 'native')->distinct()->count('period_task_id');
        $minimum = (int) $policy['minimum_confirmed'];

        return ['task_ids' => $tasks, 'confirmed' => $confirmed, 'minimum' => $minimum, 'complete' => $tasks !== [] && $confirmed >= $minimum];
    }
}
