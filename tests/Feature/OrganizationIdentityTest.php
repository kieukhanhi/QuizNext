<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class OrganizationIdentityTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-test-passphrase-only';

    private function admin(): User
    {
        app(BootstrapAdministrator::class)->create('test-admin', self::PASSWORD);

        return User::query()->where('login', 'test-admin')->firstOrFail();
    }

    private function employee(string $code): int
    {
        return (int) DB::table('employees')->insertGetId(['code' => $code, 'full_name' => 'Synthetic '.$code, 'employment_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function account(int $employee, string $login): User
    {
        return User::query()->create(['employee_id' => $employee, 'login' => $login, 'email' => $login.'@example.invalid', 'email_verified_at' => now(), 'password' => Hash::make(self::PASSWORD), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1]);
    }

    private function authenticateAs(User $user): self
    {
        $user->refresh();

        return $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    public function test_bootstrap_and_login_logout(): void
    {
        $admin = $this->admin();
        $this->assertNotSame(self::PASSWORD, $admin->password);
        $this->post('/login', ['login' => 'test-admin', 'password' => self::PASSWORD])->assertRedirect('/workspace');
        $this->assertAuthenticatedAs($admin);
        $this->withoutVite()->get('/workspace')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.login', 'outcome' => 'success']);
    }

    public function test_guest_and_production_guard(): void
    {
        $this->get('/admin/employees')->assertRedirect('/login');
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/login')->assertNotFound();
    }

    public function test_admin_employee_crud_and_duplicate_validation(): void
    {
        $this->authenticateAs($this->admin());
        $data = ['code' => 'SYN-001', 'full_name' => 'Synthetic Employee', 'employment_status' => 'active'];
        $this->post('/admin/employees', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', $data);
        $this->post('/admin/employees', $data)->assertSessionHasErrors('code');
        $id = DB::table('employees')->where('code', 'SYN-001')->value('id');
        $this->patch('/admin/employees/'.$id, [...$data, 'employment_status' => 'leave'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', ['id' => $id, 'employment_status' => 'leave']);
        $this->withoutVite()->get('/admin/employees')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Employees')->where('employees.total', 1));
    }

    public function test_manager_scope_and_employee_denied(): void
    {
        $admin = $this->admin();
        $managerId = $this->employee('SYN-MGR');
        $reportId = $this->employee('SYN-REPORT');
        $outsiderId = $this->employee('SYN-OUT');
        $manager = $this->account($managerId, 'test-manager');
        $outsider = $this->account($outsiderId, 'test-employee');
        app(GrantService::class)->grant((int) $admin->id, (int) $manager->id, 'manager', 'supervised', null);
        app(GrantService::class)->grant((int) $admin->id, (int) $outsider->id, 'employee', 'self', null);
        DB::table('employee_manager_links')->insert(['employee_id' => $reportId, 'manager_id' => $managerId, 'relation_type' => 'team_leader', 'valid_from' => now()->subMinute(), 'valid_until' => null, 'source_quality' => 'verified', 'created_at' => now(), 'updated_at' => now()]);
        $this->authenticateAs($manager)->withoutVite()->get('/admin/employees')->assertOk()->assertInertia(fn ($p) => $p->where('employees.total', 1)->where('employees.data.0.code', 'SYN-REPORT'));
        $this->get('/admin/accounts')->assertForbidden();
        $this->post('/admin/employees', ['code' => 'NO'])->assertForbidden();
        $this->get('/admin/employees/export')->assertForbidden();
        $this->authenticateAs($outsider)->get('/admin/employees')->assertForbidden();
        $this->withoutVite()->get('/profile')->assertOk()->assertInertia(fn ($p) => $p->where('profile.code', 'SYN-OUT'));
    }

    public function test_revoked_session_and_invalid_scope(): void
    {
        $admin = $this->admin();
        $user = $this->account($this->employee('SYN-A'), 'test-user');
        $this->authenticateAs($admin);
        $this->post('/admin/grants', ['user_id' => $user->id, 'role' => 'employee', 'scope' => 'organization', 'current_password' => self::PASSWORD])->assertSessionHasErrors('role');
        $this->post('/admin/grants', ['user_id' => $user->id, 'role' => 'employee', 'scope' => 'self', 'current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->authenticateAs($user);
        DB::table('users')->where('id', $user->id)->increment('auth_version');
        // Refresh guard model to simulate the next request's user retrieval.
        $user->refresh();
        $this->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_catalog_and_manager_cycle_rejected(): void
    {
        $this->authenticateAs($this->admin());
        $this->post('/admin/catalogs/units', ['code' => 'U1', 'name' => 'Unit 1', 'state' => 'active'])->assertSessionHasNoErrors();
        $unit = DB::table('org_units')->where('code', 'U1')->value('id');
        $this->post('/admin/catalogs/units/'.$unit, ['code' => 'U1', 'name' => 'Unit 1', 'state' => 'active', 'parent_id' => $unit])->assertSessionHasErrors('parent_id');
        $a = $this->employee('A');
        $b = $this->employee('B');
        $this->post('/admin/manager-links', ['employee_id' => $a, 'manager_id' => $b, 'relation_type' => 'team_leader'])->assertRedirect('/admin/manager-links')->assertSessionHasNoErrors();
        $this->withoutVite()->get('/admin/manager-links')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/ManagerLinks')
            ->where('links.total', 1)->where('links.data.0.employee_code', 'A')
            ->where('links.data.0.manager_code', 'B')->has('links.data.0.employee_name')
            ->has('links.data.0.manager_name')->where('links.data.0.relation_type', 'team_leader'));
        $this->get('/admin/manager-links?relation_type=regional_manager')->assertOk()->assertInertia(fn ($p) => $p->where('links.total', 0));
        $this->get('/admin/catalogs')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Catalogs')->missing('links')->missing('employees'));
        $this->post('/admin/manager-links', ['employee_id' => $b, 'manager_id' => $a, 'relation_type' => 'team_leader'])->assertSessionHasErrors('manager_id');
    }

    public function test_csv_import_all_or_nothing_and_export(): void
    {
        $this->authenticateAs($this->admin());
        $bad = UploadedFile::fake()->createWithContent('bad.csv', "code,full_name,employment_status\nSYN-A,Synthetic A,active\nSYN-A,Synthetic Duplicate,active\n");
        $this->post('/admin/employees/import', ['file' => $bad])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('employees', 0);
        $good = UploadedFile::fake()->createWithContent('good.csv', "code,full_name,employment_status\nSYN-A,Synthetic A,active\n");
        $this->post('/admin/employees/import', ['file' => $good])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('employees', 1);
        $this->get('/admin/employees/export')->assertOk()->assertDownload('quiznext-employees.csv');
    }

    public function test_reset_token_one_time_and_verified_email(): void
    {
        Mail::fake();
        $user = $this->account($this->employee('SYN-R'), 'test-reset');
        $token = str_repeat('a', 64);
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => hash('sha256', $token), 'created_at' => now()]);
        $payload = ['email' => $user->email, 'token' => $token, 'password' => 'new-synthetic-passphrase', 'password_confirmation' => 'new-synthetic-passphrase'];
        $this->post('/reset-password', $payload)->assertRedirect('/login');
        $user->refresh();
        $this->assertTrue(Hash::check($payload['password'], $user->password));
        $this->assertSame(2, $user->auth_version);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_account_disable_enable_and_audit(): void
    {
        $admin = $this->admin();
        $user = $this->account($this->employee('SYN-STATE'), 'test-state');
        $this->authenticateAs($admin);
        $this->post('/admin/accounts/'.$user->id.'/disable', ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'state' => 'disabled']);
        $this->post('/admin/accounts/'.$user->id.'/enable', ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'state' => 'pending', 'password' => null]);
        $this->withoutVite()->get('/admin/audit')->assertOk()->assertInertia(fn ($page) => $page->component('Admin/AuditHistory'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.enable_pending', 'resource_id' => (string) $user->id]);
    }
}
