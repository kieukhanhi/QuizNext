<?php

namespace App\Modules\Organization\Contracts;

interface EmployeeDirectory
{
    /** @return list<int> */
    public function supervisedIds(int $employeeId): array;

    /** @return list<int> */
    public function unitEmployeeIds(int $unitId): array;

    /** @return list<array{id:int,code:string,full_name:string,group_id:?int,org_unit_id:?int,position_id:?int,employment_status:string}> */
    public function evaluationCandidates(string $search, int $limit = 100): array;

    /** @return array{id:int,code:string,full_name:string,group_id:?int,org_unit_id:?int,position_id:?int,employment_status:string}|null */
    public function evaluationSnapshot(int $employeeId): ?array;

    public function canAuthenticate(int $employeeId): bool;
}
