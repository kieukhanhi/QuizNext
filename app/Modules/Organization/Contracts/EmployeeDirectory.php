<?php

namespace App\Modules\Organization\Contracts;

interface EmployeeDirectory
{
    /** @return list<int> */
    public function supervisedIds(int $employeeId): array;

    /** @return list<int> */
    public function unitEmployeeIds(int $unitId): array;

    public function canAuthenticate(int $employeeId): bool;
}
