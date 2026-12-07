<?php

namespace App\Modules\Organization\Infrastructure;

use App\Modules\Organization\Contracts\EmployeeDirectory;
use Illuminate\Support\Facades\DB;

final class DatabaseEmployeeDirectory implements EmployeeDirectory
{
    public function evaluationCandidates(string $search, int $limit = 100): array
    {
        return DB::table('employees')
            ->where(fn ($q) => $q->where('code', 'like', '%'.$search.'%')->orWhere('full_name', 'like', '%'.$search.'%'))
            ->orderBy('code')->limit(max(1, min(100, $limit)))
            ->get(['id', 'code', 'full_name', 'group_id', 'org_unit_id', 'position_id', 'employment_status'])
            ->map(fn ($row) => $this->snapshot($row))->all();
    }

    public function evaluationSnapshot(int $employeeId): ?array
    {
        $row = DB::table('employees')->where('id', $employeeId)->first(['id', 'code', 'full_name', 'group_id', 'org_unit_id', 'position_id', 'employment_status']);

        return $row === null ? null : $this->snapshot($row);
    }

    /** @return array{id:int,code:string,full_name:string,group_id:?int,org_unit_id:?int,position_id:?int,employment_status:string} */
    private function snapshot(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'code' => (string) $row->code,
            'full_name' => (string) $row->full_name,
            'group_id' => $row->group_id === null ? null : (int) $row->group_id,
            'org_unit_id' => $row->org_unit_id === null ? null : (int) $row->org_unit_id,
            'position_id' => $row->position_id === null ? null : (int) $row->position_id,
            'employment_status' => (string) $row->employment_status,
        ];
    }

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
