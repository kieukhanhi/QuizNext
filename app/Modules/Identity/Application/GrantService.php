<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GrantService
{
    public function __construct(private AccessControl $access, private AuditWriter $audit) {}

    public function grant(int $actor, int $userId, string $role, string $scope, ?int $unitId): void
    {
        DB::transaction(function () use ($actor, $userId, $role, $scope, $unitId): void {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);
            abort_unless($this->access->global($actor, 'identity.manage'), 403);
            abort_if($actor === $userId, 403);
            $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            abort_if($user === null, 404);
            $roleId = DB::table('roles')->where('code', $role)->where('state', 'active')->value('id');
            $allowed = match ($role) {
                'system_admin', 'hr' => $scope === 'organization' && $unitId === null,
                'manager' => in_array($scope, ['supervised', 'organization'], true) && ($scope !== 'organization' || $unitId !== null),
                'employee' => $scope === 'self',
                default => false,
            };
            if (! $allowed || $roleId === null || ($scope !== 'organization' && $unitId !== null) || (in_array($scope, ['self', 'supervised'], true) && $user->employee_id === null)) {
                throw ValidationException::withMessages(['role' => 'Vai trò hoặc phạm vi không hợp lệ.']);
            }
            $key = $scope === 'organization' ? 'organization:'.($unitId ?? 'all') : $scope;
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $existing = DB::table('user_role_grants')->where('user_id', $userId)->where('role_id', $roleId)->where('scope_key', $key)->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))->exists();
            if ($existing) {
                throw ValidationException::withMessages(['role' => 'Quyền đã tồn tại.']);
            }
            DB::table('user_role_grants')->insert(['user_id' => $userId, 'role_id' => $roleId, 'scope_type' => $scope, 'org_unit_id' => $unitId, 'scope_key' => $key, 'granted_by' => $actor, 'valid_from' => $now, 'valid_until' => null, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('users')->where('id', $userId)->increment('auth_version');
            $this->audit->record($actor, 'identity.grant', 'user', (string) $userId);
        });
    }

    public function revoke(int $actor, int $grantId): void
    {
        DB::transaction(function () use ($actor, $grantId): void {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);
            abort_unless($this->access->global($actor, 'identity.manage'), 403);
            $grant = DB::table('user_role_grants')->where('id', $grantId)->lockForUpdate()->first();
            abort_if($grant === null, 404);
            abort_if((int) $grant->user_id === $actor, 403);
            if ($grant->revoked_at === null) {
                DB::table('user_role_grants')->where('id', $grantId)->update(['revoked_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'updated_at' => now('UTC')]);
                DB::table('users')->where('id', $grant->user_id)->increment('auth_version');
                $this->audit->record($actor, 'identity.revoke', 'grant', (string) $grantId);
            }
        });
    }
}
