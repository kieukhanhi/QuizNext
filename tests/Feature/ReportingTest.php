<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Modules\Reporting\Application\ReportColumns;
use App\Modules\Reporting\Application\ReportExport;
use App\Modules\Reporting\Application\ReportReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

final class ReportingTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-report-test-passphrase';

    private function insert(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId([...$data, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }

    private function loginAs(User $user): void
    {
        $user->refresh();
        $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    private function account(User $admin, string $login, string $role, int $group): User
    {
        $employee = $this->insert('employees', ['code' => strtoupper($login), 'full_name' => $login === 'report-staff' ? '=Synthetic & <staff>' : 'Synthetic '.$login, 'group_id' => $group, 'employment_status' => 'active']);
        $user = User::query()->create(['employee_id' => $employee, 'login' => $login, 'email' => $login.'@example.invalid', 'password' => Hash::make(self::PASSWORD), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1]);
        app(GrantService::class)->grant((int) $admin->id, (int) $user->id, $role, $role === 'manager' ? 'supervised' : 'self', null);

        return $user;
    }

    private function cycle(string $code, array $users): array
    {
        $cycle = $this->insert('evaluation_cycles', ['code' => $code, 'name' => $code, 'state' => 'reviewing', 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDay()]);
        $version = $this->insert('cycle_versions', ['cycle_id' => $cycle, 'revision' => 1, 'config' => json_encode(['components' => ['knowledge' => [], 'attitude' => [], 'performance' => []]], JSON_THROW_ON_ERROR), 'state' => 'published', 'published_at' => now()]);
        $people = [];
        foreach ($users as $user) {
            $e = DB::table('employees')->where('id', $user->employee_id)->first();
            $people[$user->id] = $this->insert('evaluation_participants', ['cycle_id' => $cycle, 'cycle_version_id' => $version, 'employee_id' => $e->id, 'group_id' => $e->group_id, 'scope_snapshot' => json_encode(['code' => $e->code, 'full_name' => $e->full_name, 'component_exemptions' => []], JSON_THROW_ON_ERROR), 'eligibility_state' => 'eligible']);
        }

        return [$cycle, $people];
    }

    private function publish(int $participant, int $rule, ?string $score, string $rating, int $revision = 1): int
    {
        $id = $this->insert('evaluation_results', ['participant_id' => $participant, 'revision' => $revision, 'rule_version_id' => $rule, 'input_snapshot' => '{}', 'intermediate_values' => json_encode(['rating_label' => $rating, 'work_score' => null], JSON_THROW_ON_ERROR), 'final_score' => $score, 'rating_code' => 'SYN', 'state' => 'published', 'origin' => 'native', 'published_at' => now(), 'lock_version' => 1]);
        $this->insert('published_result_pointers', ['participant_id' => $participant, 'result_id' => $id, 'published_at' => now()]);

        return $id;
    }

    private function fixture(): array
    {
        app(BootstrapAdministrator::class)->create('report-admin', self::PASSWORD);
        $admin = User::query()->where('login', 'report-admin')->firstOrFail();
        $this->loginAs($admin);
        $group = $this->insert('employee_groups', ['code' => 'SYN-REPORT', 'name' => 'Synthetic report group', 'state' => 'active']);
        $outsideGroup = $this->insert('employee_groups', ['code' => 'SYN-OTHER', 'name' => 'Synthetic outside group', 'state' => 'active']);
        $staff = $this->account($admin, 'report-staff', 'employee', $group);
        $outside = $this->account($admin, 'report-outside', 'employee', $outsideGroup);
        $manager = $this->account($admin, 'report-manager', 'manager', $group);
        $this->insert('employee_manager_links', ['employee_id' => $staff->employee_id, 'manager_id' => $manager->employee_id, 'relation_type' => 'line_manager', 'valid_from' => now()->subDay(), 'source_quality' => 'verified']);
        [$a, $pa] = $this->cycle('SYN-CYCLE-A', [$staff, $outside]);
        [$b, $pb] = $this->cycle('SYN-CYCLE-B', [$staff, $outside]);
        [$c, $pc] = $this->cycle('SYN-CYCLE-C', [$staff]);
        $r = $this->insert('scoring_rules', ['code' => 'SYN-REPORT-RULE', 'name' => 'Synthetic reference only', 'state' => 'active']);
        $rule = $this->insert('scoring_rule_versions', ['rule_id' => $r, 'revision' => 1, 'formula_kind' => 'weighted', 'config' => '{}', 'rounding_policy' => '{}', 'state' => 'retired', 'published_at' => now()]);
        $otherRule = $this->insert('scoring_rule_versions', ['rule_id' => $r, 'revision' => 2, 'formula_kind' => 'matrix', 'config' => '{}', 'rounding_policy' => '{}', 'state' => 'published', 'published_at' => now()]);
        $published = $this->publish($pa[$staff->id], $rule, '98.125000', 'Synthetic A');
        $this->publish($pb[$staff->id], $rule, '102.125000', 'Synthetic B');
        $this->publish($pc[$staff->id], $otherRule, null, 'Synthetic matrix');
        $this->publish($pa[$outside->id], $otherRule, null, 'Synthetic outside');
        $this->insert('evaluation_results', ['participant_id' => $pa[$staff->id], 'revision' => 2, 'rule_version_id' => $rule, 'input_snapshot' => '{}', 'intermediate_values' => '{"rating_label":"Hidden draft"}', 'final_score' => '999', 'rating_code' => 'HIDDEN', 'state' => 'draft', 'origin' => 'native', 'lock_version' => 1]);
        foreach (['published', 'graded'] as $i => $state) {
            $attempt = $this->insert('exam_attempts', ['participant_id' => $pa[$staff->id], 'cycle_id' => $a, 'attempt_no' => $i + 1, 'state' => $state, 'origin' => 'native', 'lock_version' => 1]);
            $this->insert('knowledge_results', ['attempt_id' => $attempt, 'question_count' => 10, 'correct_count' => $i === 0 ? 9 : 2, 'percentage' => $i === 0 ? 90 : 20, 'origin' => 'native', 'quality' => 'complete']);
        }
        $template = $this->insert('assessment_templates', ['code' => 'SYN-ATT', 'name' => 'Synthetic attitude', 'state' => 'active']);
        $tv = $this->insert('assessment_template_versions', ['template_id' => $template, 'revision' => 1, 'state' => 'published', 'published_at' => now()]);
        $this->insert('assessment_criteria', ['template_version_id' => $tv, 'ordinal' => 1, 'prompt' => 'Synthetic criterion', 'scale' => '[]', 'max_points' => 360]);
        $this->insert('assessments', ['participant_id' => $pa[$staff->id], 'template_version_id' => $tv, 'revision' => 1, 'state' => 'approved', 'score' => 300, 'origin' => 'native', 'lock_version' => 1]);
        $this->insert('assessments', ['participant_id' => $pa[$staff->id], 'template_version_id' => $tv, 'revision' => 2, 'state' => 'draft', 'score' => 10, 'origin' => 'native', 'lock_version' => 1]);
        $this->insert('performance_results', ['participant_id' => $pa[$staff->id], 'revision' => 1, 'score' => '110.125', 'state' => 'approved', 'source_kind' => 'manual']);
        $this->insert('performance_results', ['participant_id' => $pa[$staff->id], 'revision' => 2, 'score' => '999', 'state' => 'draft', 'source_kind' => 'manual']);
        $period = $this->insert('passport_periods', ['year' => 2027, 'period_no' => 1, 'name' => 'Synthetic Passport', 'state' => 'closed', 'completion_policy' => '{"minimum_confirmed":1,"roster":{}}']);
        $task = $this->insert('passport_tasks', ['code' => 'SYN-PASS', 'name' => 'Synthetic task', 'state' => 'active']);
        $taskVersion = $this->insert('passport_task_versions', ['task_id' => $task, 'revision' => 1, 'name' => 'Synthetic task', 'state' => 'published']);
        $pt = $this->insert('passport_period_tasks', ['period_id' => $period, 'task_version_id' => $taskVersion]);
        DB::table('passport_periods')->where('id', $period)->update(['completion_policy' => json_encode(['minimum_confirmed' => 1, 'roster' => [$pt => [(int) $staff->employee_id, (int) $outside->employee_id]]], JSON_THROW_ON_ERROR)]);
        $this->insert('passport_submissions', ['employee_id' => $staff->employee_id, 'period_task_id' => $pt, 'revision' => 1, 'task_name' => 'Synthetic activity', 'state' => 'confirmed', 'origin' => 'native']);

        return compact('admin', 'staff', 'outside', 'manager', 'a', 'b', 'c', 'pa', 'published', 'period', 'group');
    }

    public function test_role_scope_and_every_report_uses_persisted_sources(): void
    {
        $d = $this->fixture();
        $reader = app(ReportReader::class);
        $filters = ['cycle_id' => $d['a']];
        $all = $reader->read((int) $d['admin']->id, 'combined', $filters);
        $this->assertCount(2, $all);
        $this->assertSame('98.125000', $all[0]['score']);
        $this->assertSame($d['published'], $all[0]['source_id']);
        $this->assertNull($all[1]['score']);
        $this->assertSame('Synthetic outside', $all[1]['rating_label']);
        foreach ([$d['staff'], $d['manager']] as $actor) {
            $this->loginAs($actor);
            $rows = $reader->read((int) $actor->id, 'combined', $filters);
            $this->assertCount(1, $rows);
            $this->assertSame((int) $d['staff']->employee_id, $rows[0]['employee_id']);
            $this->assertSame([], $reader->read((int) $actor->id, 'combined', [...$filters, 'employee_id' => $d['outside']->employee_id]));
            $this->withoutVite()->get('/reports/combined?cycle_id='.$d['a'])->assertOk()->assertInertia(fn ($p) => $p->where('summary.people', 1)->where('rows.data.0.score', '98.125000')->where('rows.data.0.rating_label', 'Synthetic A'));
            $this->get('/reports')->assertOk()->assertInertia(fn ($p) => $p->has('cards', 5));
        }
        $id = (int) $d['staff']->id;
        $knowledge = $reader->read($id, 'knowledge', $filters);
        $this->assertCount(2, $knowledge);
        $this->assertSame('90.000000', $knowledge[0]['score']);
        $this->assertSame('unreleased', $knowledge[1]['state']);
        $this->assertNull($knowledge[1]['score']);
        $this->assertNull($knowledge[1]['correct_count']);
        $attitude = $reader->read($id, 'attitude', $filters)[0];
        $this->assertSame('300.000000', $attitude['score']);
        $this->assertSame(360, $attitude['maximum']);
        $this->assertSame('110.125000', $reader->read($id, 'performance', $filters)[0]['score']);
        $passport = $reader->read($id, 'passport', ['cycle_id' => $d['period']]);
        $this->assertCount(1, $passport);
        $this->assertSame('complete', $passport[0]['state']);
        $this->assertSame(1, $passport[0]['confirmed']);
        $comparison = $reader->read($id, 'comparison', [...$filters, 'other_cycle_id' => $d['b']]);
        $this->assertSame('4.000000', $comparison[0]['delta']);
        $comparison = $reader->read($id, 'comparison', [...$filters, 'other_cycle_id' => $d['c']]);
        $this->assertNull($comparison[0]['delta']);
        $this->assertSame('not_comparable', $comparison[0]['state']);
        $this->assertSame('Synthetic matrix', $comparison[0]['rating_b']);
        $this->loginAs($d['outside']);
        $this->get('/reports/combined?cycle_id='.$d['c'])->assertNotFound();
    }

    public function test_xlsx_matches_filtered_snapshot_is_safe_and_owner_scope_is_rechecked(): void
    {
        Storage::fake('report_exports');
        $d = $this->fixture();
        $this->loginAs($d['manager']);
        $filters = ['cycle_id' => $d['a'], 'search' => 'REPORT-STAFF', 'state' => 'published'];
        $rows = app(ReportReader::class)->read((int) $d['manager']->id, 'combined', $filters);
        $snapshot = ReportColumns::hash($rows);
        $this->post('/reports/combined/export', [...$filters, 'snapshot' => str_repeat('0', 64)])->assertSessionHasErrors('snapshot');
        $this->post('/reports/combined/export', [...$filters, 'snapshot' => $snapshot])->assertSessionHasNoErrors();
        $export = DB::table('report_exports')->first();
        $file = DB::table('stored_files')->where('id', $export->file_id)->first();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('report_exports')->path($file->storage_key)));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $meta = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        $this->assertIsString($xml);
        $this->assertIsString($meta);
        $this->assertStringContainsString('98.125000', $xml);
        $this->assertStringContainsString('=Synthetic &amp; &lt;staff&gt;', $xml);
        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertStringNotContainsString('REPORT-OUTSIDE', $xml);
        $this->assertStringNotContainsString('Hidden draft', $xml);
        $this->assertStringContainsString($snapshot, $meta);
        $this->get('/reports/exports/'.$export->id)->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->loginAs($d['staff']);
        $this->get('/reports/exports/'.$export->id)->assertNotFound();
        $this->loginAs($d['manager']);
        DB::table('employee_manager_links')->where('employee_id', $d['staff']->employee_id)->delete();
        $this->get('/reports/exports/'.$export->id)->assertForbidden();
        DB::table('report_exports')->where('id', $export->id)->update(['expires_at' => now()->subSecond()]);
        $this->get('/reports/exports/'.$export->id)->assertNotFound();
        $this->assertSame(1, app(ReportExport::class)->prune());
        Storage::disk('report_exports')->assertMissing($file->storage_key);
        $this->assertDatabaseHas('report_exports', ['id' => $export->id, 'state' => 'expired']);
    }

    public function test_production_guard(): void
    {
        $this->get('/reports')->assertRedirect('/login');
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/reports')->assertNotFound();
        $this->get('/reports/combined')->assertNotFound();
    }
}
