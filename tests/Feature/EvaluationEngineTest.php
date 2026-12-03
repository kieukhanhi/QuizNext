<?php

namespace Tests\Feature;

use App\Modules\Evaluation\Contracts\EvaluationContext;
use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class EvaluationEngineTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-evaluation-passphrase';

    private function admin(): User
    {
        app(BootstrapAdministrator::class)->create('evaluation-admin', self::PASSWORD);

        return User::query()->where('login', 'evaluation-admin')->firstOrFail();
    }

    private function authenticateAs(User $user): void
    {
        $user->refresh();
        $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    private function employee(string $code, string $state = 'active'): int
    {
        return (int) DB::table('employees')->insertGetId(['code' => $code, 'full_name' => 'Synthetic '.$code, 'employment_status' => $state, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function account(int $employee, string $login): User
    {
        return User::query()->create(['employee_id' => $employee, 'login' => $login, 'email' => $login.'@example.invalid', 'password' => Hash::make(self::PASSWORD), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1]);
    }

    private function payload(string $code = 'SYN-CYCLE'): array
    {
        return ['code' => $code, 'name' => 'Synthetic '.$code, 'starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-02-01T00:00', 'components' => ['knowledge' => ['starts_at' => '2027-01-02T00:00', 'ends_at' => '2027-01-20T00:00'], 'attitude' => ['starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-02-01T00:00']]];
    }

    private function createCycle(string $code = 'SYN-CYCLE'): int
    {
        $this->post('/evaluations', $this->payload($code))->assertSessionHasNoErrors();
        $id = (int) DB::table('evaluation_cycles')->where('code', $code)->value('id');
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function enroll(int $cycle, int $employee): int
    {
        $this->post('/evaluations/'.$cycle.'/participants', ['employee_ids' => [$employee]])->assertSessionHasNoErrors();

        return (int) DB::table('evaluation_participants')->where('cycle_id', $cycle)->where('employee_id', $employee)->value('id');
    }

    private function decide(int $cycle, int $participant, array $input = []): void
    {
        $this->patch('/evaluations/'.$cycle.'/participants/'.$participant, [...['eligibility_state' => 'eligible'], ...$input])->assertSessionHasNoErrors();
    }

    public function test_revision_conflict_and_copy_are_isolated(): void
    {
        $this->authenticateAs($this->admin());
        $id = $this->createCycle();
        $person = $this->enroll($id, $this->employee('SYN-A'));
        $original = DB::table('cycle_versions')->where('cycle_id', $id)->value('config');
        $input = $this->payload();
        $input['components']['knowledge']['ends_at'] = '2027-01-25T00:00';
        $this->patch('/evaluations/'.$id, [...$input, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cycle_versions', ['cycle_id' => $id, 'revision' => 1, 'state' => 'retired']);
        $this->assertSame($original, DB::table('cycle_versions')->where('cycle_id', $id)->where('revision', 1)->value('config'));
        $v2 = DB::table('cycle_versions')->where('cycle_id', $id)->where('revision', 2)->value('id');
        $this->assertDatabaseHas('evaluation_participants', ['id' => $person, 'cycle_version_id' => $v2]);
        $this->patch('/evaluations/'.$id, [...$input, 'revision' => 1])->assertSessionHasErrors('revision');
        $this->post('/evaluations/'.$id.'/copy', ['code' => 'SYN-COPY', 'name' => 'Synthetic copy', 'starts_at' => '2027-03-01T00:00', 'ends_at' => '2027-04-01T00:00'])->assertSessionHasNoErrors();
        $copy = DB::table('evaluation_cycles')->where('code', 'SYN-COPY')->value('id');
        $this->assertDatabaseMissing('evaluation_participants', ['cycle_id' => $copy]);
        $this->assertDatabaseHas('cycle_versions', ['cycle_id' => $copy, 'revision' => 1, 'state' => 'draft']);
    }

    public function test_validation_duplicate_enrollment_and_cross_cycle_write(): void
    {
        $this->authenticateAs($this->admin());
        $bad = $this->payload('BAD');
        $bad['components']['knowledge']['starts_at'] = '2026-12-31T00:00';
        $this->post('/evaluations', $bad)->assertSessionHasErrors('components');
        $this->assertDatabaseMissing('evaluation_cycles', ['code' => 'BAD']);
        $id = $this->createCycle();
        $other = $this->createCycle('SYN-OTHER');
        $e = $this->employee('SYN-B');
        $p = $this->enroll($id, $e);
        $this->post('/evaluations/'.$id.'/participants', ['employee_ids' => [$e]])->assertSessionHasErrors('employee_ids');
        $this->patch('/evaluations/'.$other.'/participants/'.$p, ['eligibility_state' => 'eligible'])->assertNotFound();
        $this->delete('/evaluations/'.$other.'/participants/'.$p)->assertNotFound();
        $this->patch('/evaluations/'.$id.'/participants/'.$p, ['eligibility_state' => 'exempt'])->assertSessionHasErrors('eligibility_reason');
        $this->patch('/evaluations/'.$id.'/participants/'.$p, ['eligibility_state' => 'eligible', 'component_exemptions' => ['performance' => 'Not in cycle']])->assertSessionHasErrors('component_exemptions');
        $inactive = $this->enroll($id, $this->employee('SYN-INACTIVE', 'resigned'));
        $this->patch('/evaluations/'.$id.'/participants/'.$inactive, ['eligibility_state' => 'eligible'])->assertSessionHasErrors('eligibility_state');
    }

    public function test_publish_activate_review_complete_archive_and_immutability(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 30)->setTime(0, 0));
        $this->authenticateAs($this->admin());
        $id = $this->createCycle();
        $p = $this->enroll($id, $this->employee('SYN-C'));
        $url = '/evaluations/'.$id.'/transition';
        $this->post($url, ['state' => 'scheduled', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->decide($id, $p, ['component_exemptions' => ['attitude' => 'Synthetic exemption']]);
        $this->post($url, ['state' => 'scheduled', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cycle_versions', ['cycle_id' => $id, 'revision' => 1, 'state' => 'published']);
        $this->patch('/evaluations/'.$id, [...$this->payload(), 'revision' => 1])->assertStatus(409);
        $this->delete('/evaluations/'.$id.'/participants/'.$p)->assertStatus(409);
        $this->post($url, ['state' => 'active', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->travelTo(now('UTC')->setDate(2027, 1, 5)->setTime(0, 0));
        $this->post($url, ['state' => 'active', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post($url, ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasErrors('state');
        $context = app(EvaluationContext::class);
        $this->assertSame($p, DB::transaction(fn () => $context->requireOpenComponent($p, $id, 'knowledge'))['participant_id']);
        try {
            DB::transaction(fn () => $context->requireOpenComponent($p, $id, 'attitude'));
            $this->fail('Exempt component was allowed.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->travelTo(now('UTC')->setDate(2027, 1, 20)->setTime(0, 0));
        try {
            DB::transaction(fn () => $context->requireOpenComponent($p, $id, 'knowledge'));
            $this->fail('Deadline was inclusive.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $this->post($url, ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasNoErrors();
        $locked = DB::table('evaluation_cycles')->where('id', $id)->value('locked_at');
        $this->assertNotNull($locked);
        $this->post($url, ['state' => 'archived', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_cycles', ['id' => $id, 'state' => 'archived', 'locked_at' => $locked]);
        $this->post($url, ['state' => 'active', 'confirmed' => true])->assertStatus(409);
        $this->assertDatabaseHas('audit_logs', ['action' => 'evaluation.transition.completed', 'resource_id' => (string) $id]);
    }

    public function test_scoped_read_and_unauthorized_mutations(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 30)->setTime(0, 0));
        $admin = $this->admin();
        $this->authenticateAs($admin);
        $id = $this->createCycle();
        $draft = $this->createCycle('SYN-PRIVATE');
        $own = $this->employee('SYN-OWN');
        $other = $this->employee('SYN-OUT');
        $p = $this->enroll($id, $own);
        $q = $this->enroll($id, $other);
        $this->decide($id, $p);
        $this->decide($id, $q);
        $this->post('/evaluations/'.$id.'/transition', ['state' => 'scheduled', 'confirmed' => true])->assertSessionHasNoErrors();
        $staff = $this->account($own, 'eval-staff');
        app(GrantService::class)->grant((int) $admin->id, (int) $staff->id, 'employee', 'self', null);
        $this->authenticateAs($staff);
        $this->withoutVite()->get('/evaluations')->assertOk()->assertInertia(fn ($page) => $page->component('Evaluation/Index')->where('cycles.total', 1));
        $this->get('/evaluations/'.$id)->assertOk()->assertInertia(fn ($page) => $page->component('Evaluation/Show')->where('participants.total', 1)->where('participants.data.0.code', 'SYN-OWN')->where('canManage', false)->has('candidates', 0));
        $this->get('/evaluations/'.$draft)->assertNotFound();
        $this->post('/evaluations', $this->payload('NO'))->assertForbidden();
        $this->patch('/evaluations/'.$id.'/participants/'.$q, ['eligibility_state' => 'eligible'])->assertForbidden();
    }

    public function test_guest_and_production_guard(): void
    {
        $this->get('/evaluations')->assertRedirect('/login');
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/evaluations')->assertNotFound();
    }

    public function test_missed_scheduled_cycle_can_enter_review_after_deadline(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 30)->setTime(0, 0));
        $this->authenticateAs($this->admin());
        $id = $this->createCycle();
        $p = $this->enroll($id, $this->employee('SYN-MISSED'));
        $this->decide($id, $p);
        $url = '/evaluations/'.$id.'/transition';
        $this->post($url, ['state' => 'scheduled', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post($url, ['state' => 'reviewing', 'confirmed' => true])->assertStatus(409);
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $this->post($url, ['state' => 'active', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->post($url, ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_cycles', ['id' => $id, 'state' => 'reviewing']);
    }
}
