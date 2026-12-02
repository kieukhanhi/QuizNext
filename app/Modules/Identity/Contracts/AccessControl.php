<?php

namespace App\Modules\Identity\Contracts;

interface AccessControl
{
    public function global(int $actorId, string $permission): bool;

    /** @return list<int>|null Null means explicitly global; empty means deny. */
    public function employeeIds(int $actorId, string $permission): ?array;
}
