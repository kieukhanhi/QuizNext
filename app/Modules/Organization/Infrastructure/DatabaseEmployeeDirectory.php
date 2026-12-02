<?php

namespace App\Modules\Organization\Infrastructure;

use App\Modules\Organization\Contracts\EmployeeDirectory;
use Illuminate\Support\Facades\DB;

final class DatabaseEmployeeDirectory implements EmployeeDirectory
{
    public function canAuthenticate(int $employeeId): bool
    {
        return DB::table('employees')->where('id', $employeeId)->whereIn('employment_status', ['active', 'leave'])->exists();
    }

    /** @return list<int> */
    public function supervisedIds(int $employeeId): array
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $seen = [$employeeId => true];
        $front = [$employeeId];
        while ($front !== []) {
            $next = [];
            $ids = DB::table('employee_manager_links')->whereIn('manager_id', $front)
                ->where('valid_from', '<=', $now)->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))
                ->pluck('employee_id');
            foreach ($ids as $id) {
                $id = (int) $id;
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $next[] = $id;
                }
            }
            $front = $next;
        }
        unset($seen[$employeeId]);

        return array_keys($seen);
    }

    /** @return list<int> */
    public function unitEmployeeIds(int $unitId): array
    {
        $seen = [$unitId => true];
        $front = [$unitId];
        while ($front !== []) {
            $next = [];
            foreach (DB::table('org_units')->whereIn('parent_id', $front)->pluck('id') as $id) {
                $id = (int) $id;
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $next[] = $id;
                }
            }
            $front = $next;
        }

        return DB::table('employees')->whereIn('org_unit_id', array_keys($seen))->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
