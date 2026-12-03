<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now('UTC');
        foreach (['scoring.manage', 'scoring.publish', 'scoring.read', 'workflow.manage', 'workflow.approve', 'workflow.review'] as $code) {
            DB::table('permissions')->insertOrIgnore(['code' => $code, 'description' => null, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([
            'system_admin' => ['scoring.manage', 'scoring.publish', 'scoring.read', 'workflow.manage', 'workflow.approve'],
            'hr' => ['scoring.manage', 'scoring.publish', 'scoring.read', 'workflow.manage', 'workflow.approve'],
            'manager' => ['scoring.read', 'workflow.review'],
            'employee' => ['scoring.read'],
        ] as $code => $permissions) {
            $role = DB::table('roles')->where('code', $code)->value('id');
            if ($role === null) {
                continue;
            }
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => DB::table('permissions')->where('code', $permission)->value('id'), 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('code', ['scoring.manage', 'scoring.publish', 'scoring.read', 'workflow.manage', 'workflow.approve', 'workflow.review'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
