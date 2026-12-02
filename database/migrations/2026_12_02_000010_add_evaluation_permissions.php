<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now('UTC');
        foreach (['evaluation.read', 'evaluation.manage'] as $code) {
            DB::table('permissions')->insertOrIgnore(['code' => $code, 'description' => null, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (['system_admin', 'hr', 'manager', 'employee'] as $code) {
            $role = DB::table('roles')->where('code', $code)->value('id');
            if ($role === null) {
                continue;
            }
            foreach (in_array($code, ['system_admin', 'hr'], true) ? ['evaluation.read', 'evaluation.manage'] : ['evaluation.read'] as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => DB::table('permissions')->where('code', $permission)->value('id'), 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('code', ['evaluation.read', 'evaluation.manage'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
