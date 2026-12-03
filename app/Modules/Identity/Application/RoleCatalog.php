<?php

namespace App\Modules\Identity\Application;

use Illuminate\Support\Facades\DB;

final class RoleCatalog
{
    public const ROLES = [
        'system_admin' => ['identity.manage', 'organization.read', 'organization.manage', 'organization.export', 'organization.import', 'profile.read', 'evaluation.read', 'evaluation.manage', 'question_bank.manage', 'quiz.manage', 'assessment.manage', 'assessment.review', 'assessment.approve', 'assessment.read', 'performance.manage', 'performance.read', 'scoring.manage', 'scoring.publish', 'scoring.read', 'workflow.manage', 'workflow.approve'],
        'hr' => ['organization.read', 'organization.manage', 'organization.export', 'organization.import', 'profile.read', 'evaluation.read', 'evaluation.manage', 'question_bank.manage', 'quiz.manage', 'assessment.manage', 'assessment.review', 'assessment.approve', 'assessment.read', 'performance.manage', 'performance.read', 'scoring.manage', 'scoring.publish', 'scoring.read', 'workflow.manage', 'workflow.approve'],
        'manager' => ['organization.read', 'profile.read', 'evaluation.read', 'assessment.review', 'assessment.read', 'performance.read', 'scoring.read', 'workflow.review'],
        'employee' => ['profile.read', 'evaluation.read', 'quiz.take', 'assessment.read', 'performance.read', 'scoring.read'],
    ];

    public function install(): void
    {
        $now = now('UTC');
        foreach (self::ROLES as $role => $permissions) {
            DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role, 'state' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            $roleId = DB::table('roles')->where('code', $role)->value('id');
            foreach ($permissions as $permission) {
                DB::table('permissions')->insertOrIgnore(['code' => $permission, 'description' => null, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId, 'permission_id' => DB::table('permissions')->where('code', $permission)->value('id'),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}
