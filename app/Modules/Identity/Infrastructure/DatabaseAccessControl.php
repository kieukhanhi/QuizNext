<?php

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Organization\Contracts\EmployeeDirectory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class DatabaseAccessControl implements AccessControl
{
    public function __construct(private EmployeeDirectory $directory) {}

    /** @return Collection<int, stdClass> */
    private function grants(int $actorId, string $permission): Collection
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        return DB::table('user_role_grants as g')->join('users as u', 'u.id', '=', 'g.user_id')
            ->join('roles as r', 'r.id', '=', 'g.role_id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('u.id', $actorId)->where('u.state', 'active')->where('u.password_reset_required', false)
            ->where('r.state', 'active')->where('p.code', $permission)
            ->whereNull('g.revoked_at')->where('g.valid_from', '<=', $now)
            ->where(fn ($q) => $q->whereNull('g.valid_until')->orWhere('g.valid_until', '>', $now))
            ->get(['g.scope_type', 'g.org_unit_id', 'g.scope_key', 'u.employee_id']);
    }

    public function global(int $actorId, string $permission): bool
    {
        return $this->grants($actorId, $permission)->contains(fn ($g) => $g->scope_type === 'organization' && $g->org_unit_id === null && $g->scope_key === 'organization:all');
    }

    public function employeeIds(int $actorId, string $permission): ?array
    {
        $ids = [];
        foreach ($this->grants($actorId, $permission) as $grant) {
            $employee = (int) $grant->employee_id;
            if ($grant->scope_type === 'organization') {
                if ($grant->org_unit_id === null && $grant->scope_key === 'organization:all') {
                    return null;
                }
                if ($grant->org_unit_id !== null && $grant->scope_key === 'organization:'.$grant->org_unit_id) {
                    $ids = [...$ids, ...$this->directory->unitEmployeeIds((int) $grant->org_unit_id)];
                }
            } elseif ($employee > 0 && $grant->org_unit_id === null && $grant->scope_type === 'self' && $grant->scope_key === 'self') {
                $ids[] = $employee;
            } elseif ($employee > 0 && $grant->org_unit_id === null && $grant->scope_type === 'supervised' && $grant->scope_key === 'supervised') {
                $ids = [...$ids, ...$this->directory->supervisedIds($employee)];
            }
            // Assigned is denied until a concrete assignment contract exists.
        }

        return array_values(array_unique($ids));
    }
}
