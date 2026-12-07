<?php

namespace Tests\Feature;

use App\Modules\Assessment\Contracts\AttitudeScoreSource;
use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Modules\Performance\Contracts\PerformanceScoreSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AssessmentPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-assessment-passphrase-only';

    private function loginAs(User $user): void
    {
        $user->refresh();
        $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    private function account(User $admin, string $login, string $role): User
    {
        $id = DB::table('employees')->insertGetId(['code' => strtoupper($login), 'full_name' => 'Synthetic '.$login, 'employment_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $user = User::query()->create(['employee_id' => $id, 'login' => $login, 'email' => $login.'@example.invalid', 'password' => Hash::make(self::PASSWORD), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1]);
        app(GrantService::class)->grant((int) $admin->id, (int) $user->id, $role, $role === 'manager' ? 'supervised' : 'self', null);

        return $user;
    }

    private function setupCycle(): array
    {
        $this->travelTo(now('UTC')->setDate(2027, 1, 2)->setTime(12, 0));
        app(BootstrapAdministrator::class)->create('assessment-admin', self::PASSWORD);
        $admin = User::query()->where('login', 'assessment-admin')->firstOrFail();
        $this->loginAs($admin);
        $manager = $this->account($admin, 'reviewer', 'manager');
        $staff = $this->account($admin, 'staff', 'employee');
        $other = $this->account($admin, 'outside', 'employee');
        $exempt = $this->account($admin, 'exempt', 'employee');
        DB::table('employee_manager_links')->insert(['employee_id' => $staff->employee_id, 'manager_id' => $manager->employee_id, 'relation_type' => 'line_manager', 'valid_from' => now()->subDay(), 'source_quality' => 'verified', 'created_at' => now(), 'updated_at' => now()]);
        $window = ['starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-02-01T00:00'];
        $this->post('/evaluations', ['code' => 'SYN-ASSESSMENT', 'name' => 'Synthetic assessment cycle', ...$window, 'components' => ['attitude' => $window, 'performance' => $window]])->assertSessionHasNoErrors();
        $cycle = (int) DB::table('evaluation_cycles')->where('code', 'SYN-ASSESSMENT')->value('id');
        $this->post('/evaluations/'.$cycle.'/participants', ['employee_ids' => [$staff->employee_id, $other->employee_id, $exempt->employee_id]])->assertSessionHasNoErrors();
        $p = (int) DB::table('evaluation_participants')->where('cycle_id', $cycle)->where('employee_id', $staff->employee_id)->value('id');
        $o = (int) DB::table('evaluation_participants')->where('cycle_id', $cycle)->where('employee_id', $other->employee_id)->value('id');
        $e = (int) DB::table('evaluation_participants')->where('cycle_id', $cycle)->where('employee_id', $exempt->employee_id)->value('id');
        foreach ([$p, $o] as $id) {
            $this->patch('/evaluations/'.$cycle.'/participants/'.$id, ['eligibility_state' => 'eligible'])->assertSessionHasNoErrors();
        }
        $this->patch('/evaluations/'.$cycle.'/participants/'.$e, ['eligibility_state' => 'eligible', 'component_exemptions' => ['attitude' => 'Synthetic exemption', 'performance' => 'Synthetic exemption']])->assertSessionHasNoErrors();
        $this->post('/evaluations/'.$cycle.'/transition', ['state' => 'scheduled', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/evaluations/'.$cycle.'/transition', ['state' => 'active', 'confirmed' => true])->assertSessionHasNoErrors();

        return ['admin' => $admin, 'manager' => $manager, 'staff' => $staff, 'other' => $other, 'participant' => $p, 'outside' => $o, 'exempt' => $e, 'cycle' => $cycle];
    }

    private function templatePayload(): array
    {
        return ['code' => 'SYN-TEMPLATE', 'name' => 'Synthetic template', 'criteria' => [
            ['prompt' => 'Synthetic criterion A', 'weight' => 2, 'scale' => [['value' => 0, 'label' => 'Low'], ['value' => 20, 'label' => 'High']]],
            ['prompt' => 'Synthetic criterion B', 'weight' => 1, 'scale' => [['value' => 0, 'label' => 'Low'], ['value' => 40, 'label' => 'High']]],
        ], 'confirmed' => true];
    }

    private function template(): int
    {
        $this->post('/assessment/templates', $this->templatePayload())->assertSessionHasNoErrors();

        return (int) DB::table('assessment_template_versions')->value('id');
    }

    private function assign(array $d, int $version): int
    {
        $this->post('/assessment/assign', ['participant_id' => $d['participant'], 'template_version_id' => $version, 'reviewer_id' => $d['manager']->id])->assertSessionHasNoErrors();

        return (int) DB::table('assessments')->where('participant_id', $d['participant'])->orderByDesc('revision')->value('id');
    }

    private function answers(int $assessment, int $version, bool $submit = true): array
    {
        $rows = DB::table('assessment_answers')->where('assessment_id', $assessment)->orderBy('ordinal')->pluck('id');

        return ['lock_version' => $version, 'answers' => [['id' => $rows[0], 'value' => 20, 'comment' => 'Synthetic comment'], ['id' => $rows[1], 'value' => 40]], 'reviewer_comment' => 'Synthetic summary', 'submit_review' => $submit];
    }

    public function test_versioned_template_review_rejection_retry_and_approval(): void
    {
        $d = $this->setupCycle();
        $bad = $this->templatePayload();
        $bad['criteria'][0]['scale'][1]['value'] = 0;
        $this->post('/assessment/templates', $bad)->assertSessionHasErrors();
        $this->assertDatabaseCount('assessment_templates', 0);
        $version = $this->template();
        $a = $this->assign($d, $version);
        $template = (int) DB::table('assessment_templates')->value('id');
        $input = $this->templatePayload();
        $input['criteria'][0]['prompt'] = 'Changed criterion';
        $this->patch('/assessment/templates/'.$template, [...$input, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assessment_template_versions', ['id' => $version, 'state' => 'retired']);
        $this->assertDatabaseHas('assessment_answers', ['assessment_id' => $a, 'prompt_snapshot' => 'Synthetic criterion A']);
        $this->patch('/assessment/templates/'.$template, [...$input, 'revision' => 1])->assertSessionHasErrors('revision');
        $this->post('/assessment/assign', ['participant_id' => $d['outside'], 'template_version_id' => 2, 'reviewer_id' => $d['manager']->id])->assertForbidden();
        $this->post('/assessment/assign', ['participant_id' => $d['exempt'], 'template_version_id' => 2, 'reviewer_id' => $d['admin']->id])->assertStatus(409);
        $this->loginAs($d['staff']);
        $this->get('/assessment/'.$a)->assertNotFound();
        $this->patch('/assessment/'.$a, $this->answers($a, 1))->assertForbidden();
        $this->loginAs($d['manager']);
        $this->withoutVite()->get('/assessment/'.$a)->assertOk()->assertInertia(fn ($p) => $p->component('Assessment/Show')->where('maximum', 80)->where('canReview', true)->has('answers', 2));
        $badAnswer = $this->answers($a, 1);
        $badAnswer['answers'][0]['value'] = 19;
        $this->patch('/assessment/'.$a, $badAnswer)->assertSessionHasErrors('answers');
        $this->patch('/assessment/'.$a, $this->answers($a, 1, false))->assertSessionHasNoErrors();
        $this->patch('/assessment/'.$a, $this->answers($a, 1))->assertSessionHasErrors('lock_version');
        $this->patch('/assessment/'.$a, $this->answers($a, 2))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assessments', ['id' => $a, 'state' => 'submitted', 'score' => 80]);
        $this->patch('/assessment/'.$a, $this->answers($a, 3))->assertStatus(409);
        $this->post('/assessment/'.$a.'/decision', ['decision' => 'approved', 'lock_version' => 3])->assertForbidden();
        $this->loginAs($d['admin']);
        $this->post('/assessment/'.$a.'/decision', ['decision' => 'rejected', 'lock_version' => 3])->assertSessionHasErrors('comment');
        $this->post('/assessment/'.$a.'/decision', ['decision' => 'rejected', 'lock_version' => 3, 'comment' => 'Synthetic rejection'])->assertSessionHasNoErrors();
        $b = $this->assign($d, $version);
        $this->assertNotSame($a, $b);
        $this->loginAs($d['manager']);
        $this->patch('/assessment/'.$b, $this->answers($b, 1))->assertSessionHasNoErrors();
        $this->loginAs($d['admin']);
        $this->post('/assessment/'.$b.'/decision', ['decision' => 'approved', 'lock_version' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assessments', ['id' => $a, 'state' => 'rejected', 'score' => 80]);
        $this->assertDatabaseHas('assessments', ['id' => $b, 'state' => 'approved', 'score' => 80]);
        $this->assertSame(80, app(AttitudeScoreSource::class)->approvedScore($d['participant'])['maximum']);
        $this->loginAs($d['staff']);
        $this->get('/assessment/'.$b)->assertOk()->assertInertia(fn ($p) => $p->where('assessment.reviewer_comment', null)->where('assessment.state', 'approved')->has('answers', 0));
        $this->loginAs($d['other']);
        $this->get('/assessment/'.$b)->assertNotFound();
    }

    public function test_global_reviewer_cannot_approve_own_review_and_scope_is_rechecked(): void
    {
        $d = $this->setupCycle();
        $version = $this->template();
        $this->post('/assessment/assign', ['participant_id' => $d['participant'], 'template_version_id' => $version, 'reviewer_id' => $d['admin']->id])->assertSessionHasNoErrors();
        $a = (int) DB::table('assessments')->value('id');
        $this->patch('/assessment/'.$a, $this->answers($a, 1))->assertSessionHasNoErrors();
        $this->post('/assessment/'.$a.'/decision', ['decision' => 'approved', 'lock_version' => 2])->assertForbidden();
        $this->loginAs($d['admin']);
        $this->post('/assessment/assign', ['participant_id' => $d['outside'], 'template_version_id' => $version, 'reviewer_id' => $d['manager']->id])->assertForbidden();
    }

    public function test_performance_revision_csv_atomicity_and_scoped_results(): void
    {
        $d = $this->setupCycle();
        $input = ['participant_id' => $d['participant'], 'revision' => 0, 'score' => '110.123456', 'reason' => 'Synthetic source'];
        $this->post('/performance', [...$input, 'score' => '1e3'])->assertSessionHasErrors('score');
        $this->post('/performance', [...$input, 'participant_id' => $d['exempt']])->assertStatus(409);
        $this->post('/performance', $input)->assertSessionHasNoErrors();
        $first = (int) DB::table('performance_results')->value('id');
        $this->assertNull(app(PerformanceScoreSource::class)->approvedScore($d['participant']));
        $this->post('/performance/'.$first.'/approve', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/performance', $input)->assertSessionHasErrors('revision');
        $header = "employee_code,score,revision,reason\n";
        $csv = $header."STAFF,125.5,1,Correction\nMISSING,10,0,Invalid";
        $this->postJson('/performance/import/preview', ['cycle_id' => $d['cycle'], 'csv' => $csv])->assertUnprocessable();
        $this->post('/performance/import', ['cycle_id' => $d['cycle'], 'csv' => $csv, 'confirmed' => true, 'digest' => hash('sha256', $d['cycle']."\n".$csv)])->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('performance_results', 1);
        $valid = $header.'STAFF,125.5,1,Correction';
        $preview = $this->postJson('/performance/import/preview', ['cycle_id' => $d['cycle'], 'csv' => $valid])->assertOk()->assertJsonPath('rows.0.revision', 2);
        $this->assertDatabaseCount('performance_results', 1);
        $this->post('/performance/import', ['cycle_id' => $d['cycle'], 'csv' => $valid.' changed', 'confirmed' => true, 'digest' => $preview->json('digest')])->assertSessionHasErrors('csv');
        $this->post('/performance/import', ['cycle_id' => $d['cycle'], 'csv' => $valid, 'confirmed' => true, 'digest' => $preview->json('digest')])->assertSessionHasNoErrors();
        $second = (int) DB::table('performance_results')->where('revision', 2)->value('id');
        $this->assertDatabaseHas('performance_results', ['id' => $first, 'state' => 'approved', 'score' => 110.123456]);
        $this->post('/performance/'.$second.'/approve', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('performance_results', ['id' => $first, 'state' => 'superseded', 'score' => 110.123456]);
        $this->assertSame(2, app(PerformanceScoreSource::class)->approvedScore($d['participant'])['revision']);
        $this->loginAs($d['staff']);
        $this->withoutVite()->get('/performance')->assertOk()->assertInertia(fn ($p) => $p->component('Performance/Index')->where('results.total', 1)->where('results.data.0.revision', 2)->where('results.data.0.reason', null));
        $this->post('/performance', [...$input, 'revision' => 2])->assertForbidden();
        $this->loginAs($d['other']);
        $this->get('/performance')->assertOk()->assertInertia(fn ($p) => $p->where('results.total', 0));
    }

    public function test_deadlines_and_pending_rows_prevent_cycle_lock(): void
    {
        $d = $this->setupCycle();
        $a = $this->assign($d, $this->template());
        $this->post('/performance', ['participant_id' => $d['participant'], 'revision' => 0, 'score' => '100', 'reason' => 'Synthetic source'])->assertSessionHasNoErrors();
        $r = (int) DB::table('performance_results')->value('id');
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $url = '/evaluations/'.$d['cycle'].'/transition';
        $this->post($url, ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->loginAs($d['manager']);
        $this->patch('/assessment/'.$a, $this->answers($a, 1))->assertStatus(409);
        $this->loginAs($d['admin']);
        $this->post('/assessment/'.$a.'/decision', ['decision' => 'rejected', 'lock_version' => 1, 'comment' => 'Unfinished at deadline'])->assertSessionHasNoErrors();
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->post('/performance/'.$r.'/approve', ['confirmed' => true])->assertSessionHasNoErrors();
        // Upstream pending rows are resolved, but Phase 11 still requires published aggregate results.
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->assertDatabaseHas('evaluation_cycles', ['id' => $d['cycle'], 'state' => 'reviewing', 'locked_at' => null]);
        $this->post('/performance', ['participant_id' => $d['participant'], 'revision' => 1, 'score' => '101', 'reason' => 'Late'])->assertStatus(409);
    }

    public function test_guest_and_production_guard(): void
    {
        $this->get('/assessment')->assertRedirect('/login');
        $this->get('/performance')->assertRedirect('/login');
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/assessment')->assertNotFound();
        $this->get('/performance')->assertNotFound();
    }
}
