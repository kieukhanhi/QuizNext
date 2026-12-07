<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now('UTC');
        foreach (['reporting.read', 'reporting.export', 'knowledge.read'] as $code) {
            DB::table('permissions')->insertOrIgnore(['code' => $code, 'created_at' => $now, 'updated_at' => $now]);
            $permission = DB::table('permissions')->where('code', $code)->value('id');
            foreach (DB::table('roles')->whereIn('code', ['system_admin', 'hr', 'manager', 'employee'])->pluck('id') as $role) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('code', ['reporting.read', 'reporting.export', 'knowledge.read'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
