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
        foreach (['stored_files', 'question_categories', 'questions', 'question_versions', 'question_options', 'exams', 'exam_versions', 'exam_version_groups', 'exam_rules', 'exam_attempts', 'attempt_questions', 'attempt_options', 'attempt_answers', 'knowledge_results', 'retake_grants', 'assessment_templates', 'assessment_template_versions', 'assessment_criteria', 'assessments', 'assessment_answers', 'performance_results', 'scoring_rules', 'scoring_rule_versions', 'rating_bands', 'evaluation_results', 'published_result_pointers', 'workflow_templates', 'workflow_versions', 'workflow_instances', 'workflow_actions', 'passport_periods', 'passport_tasks', 'passport_task_versions', 'passport_period_tasks', 'passport_task_groups', 'passport_submissions', 'passport_feedback', 'passport_submission_files', 'notification_templates', 'notifications', 'notification_deliveries', 'support_feedback', 'help_articles', 'help_article_groups', 'report_projections', 'report_exports'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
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
