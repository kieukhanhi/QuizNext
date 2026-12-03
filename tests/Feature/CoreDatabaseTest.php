<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CoreDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_organization_and_evaluation_tables(): void
    {
        foreach (['sessions', 'password_reset_tokens', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'audit_logs', 'outbox_events', 'processed_events'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        foreach (['org_units', 'positions', 'employee_groups', 'employees', 'employee_manager_links', 'users', 'roles', 'permissions', 'role_permissions', 'user_role_grants', 'evaluation_cycles', 'cycle_versions', 'evaluation_participants'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->assertFalse(Schema::hasTable('exam_attempts'));
    }

    public function test_event_deduplication_constraint(): void
    {
        $row = [
            'event_uuid' => '00000000-0000-4000-8000-000000000001',
            'handler' => 'test-handler',
            'processed_at' => '2026-01-01 00:00:00',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ];
        DB::table('processed_events')->insert($row);
        $this->assertSame(0, DB::table('processed_events')->insertOrIgnore($row));
        $this->assertSame(1, DB::table('processed_events')->count());
    }
}
