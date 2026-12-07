<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Modules\Notification\Jobs\DeliverNotification;
use App\Modules\Passport\Application\PassportProgress;
use App\Modules\Passport\Application\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PassportNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-passport-test-passphrase';

    private function loginAs(User $user): void
    {
        $user->refresh();
        $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    private function account(User $admin, string $login, int $group): User
    {
        $id = DB::table('employees')->insertGetId(['code' => strtoupper($login), 'full_name' => 'Synthetic '.$login, 'group_id' => $group, 'employment_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $user = User::query()->create(['employee_id' => $id, 'login' => $login, 'email' => $login.'@example.invalid', 'password' => Hash::make(self::PASSWORD), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1]);
        app(GrantService::class)->grant((int) $admin->id, (int) $user->id, 'employee', 'self', null);

        return $user;
    }

    private function setupPassport(): array
    {
        $this->travelTo(now('UTC')->setDate(2027, 1, 2)->setTime(12, 0));
        app(BootstrapAdministrator::class)->create('passport-admin', self::PASSWORD);
        $admin = User::query()->where('login', 'passport-admin')->firstOrFail();
        $this->loginAs($admin);
        $group = (int) DB::table('employee_groups')->insertGetId(['code' => 'SYN-PASS', 'name' => 'Synthetic passport group', 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $outsideGroup = (int) DB::table('employee_groups')->insertGetId(['code' => 'SYN-OUT', 'name' => 'Synthetic other group', 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $staff = $this->account($admin, 'passport-staff', $group);
        $outside = $this->account($admin, 'passport-outside', $outsideGroup);
        $task = ['code' => 'SYN-TASK', 'name' => 'Synthetic safety activity', 'description' => 'Synthetic instructions', 'feedback_required' => true, 'assigned_admin_id' => $admin->id, 'group_ids' => [$group], 'confirmed' => true];
        $this->post('/passport/catalog/tasks', $task)->assertSessionHasNoErrors();
        $version = (int) DB::table('passport_task_versions')->value('id');
        $this->post('/passport/catalog/periods', ['year' => 2027, 'period_no' => 1, 'name' => 'Synthetic passport period', 'starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-01-10T00:00', 'minimum_confirmed' => 1, 'reminder_days' => 3, 'approval_reference' => 'Synthetic test policy only', 'task_version_ids' => [$version]])->assertSessionHasNoErrors();
        $period = (int) DB::table('passport_periods')->value('id');
        $periodTask = (int) DB::table('passport_period_tasks')->value('id');
        $this->post('/passport/catalog/periods/'.$period.'/transition', ['state' => 'active', 'confirmed' => true])->assertSessionHasNoErrors();

        return compact('admin', 'staff', 'outside', 'group', 'outsideGroup', 'task', 'version', 'period', 'periodTask');
    }

    public function test_passport_revision_private_evidence_review_and_period_closure(): void
    {
        Storage::fake('passport_evidence');
        $d = $this->setupPassport();
        $payload = ['revision' => 0, 'task_name' => 'Synthetic activity', 'comment' => 'Synthetic description', 'completed_on' => '2027-01-02'];
        $url = '/passport/tasks/'.$d['periodTask'].'/save';
        $task = (int) DB::table('passport_tasks')->value('id');
        $this->patch('/passport/catalog/tasks/'.$task, [...$d['task'], 'revision' => 1, 'name' => 'New version'])->assertSessionHasNoErrors();
        $this->loginAs($d['outside']);
        $this->post($url, $payload)->assertForbidden();
        $this->loginAs($d['staff']);
        $this->withoutVite()->get('/passport')->assertOk()->assertInertia(fn ($p) => $p->component('Passport/Index')->where('tasks.0.name', 'Synthetic safety activity')->where('summary.confirmed', 0));
        $this->post($url, [...$payload, 'completed_on' => '2027-01-05'])->assertSessionHasErrors('completed_on');
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $id = (int) DB::table('passport_submissions')->value('id');
        $this->post($url, $payload)->assertSessionHasErrors('revision');
        $this->post('/passport/submissions/'.$id.'/evidence', ['image' => UploadedFile::fake()->create('bad.svg', 1)])->assertSessionHasErrors('image');
        $this->post('/passport/submissions/'.$id.'/evidence', ['image' => UploadedFile::fake()->image('synthetic.png', 20, 20)])->assertSessionHasNoErrors();
        $file = (int) DB::table('stored_files')->value('id');
        $this->get('/passport/submissions/'.$id.'/evidence/'.$file)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post('/passport/submissions/'.$id.'/submit', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->post($url, [...$payload, 'revision' => 1])->assertStatus(409);
        $this->post('/passport/submissions/'.$id.'/decision', ['decision' => 'confirmed', 'body' => 'Self'])->assertForbidden();
        $this->loginAs($d['outside']);
        $this->get('/passport/submissions/'.$id)->assertNotFound();
        $this->get('/passport/submissions/'.$id.'/evidence/'.$file)->assertNotFound();
        $this->loginAs($d['admin']);
        $this->post('/passport/submissions/'.$id.'/decision', ['decision' => 'rejected', 'body' => 'Please clarify'])->assertSessionHasNoErrors();
        $this->loginAs($d['staff']);
        $this->post($url, [...$payload, 'revision' => 1])->assertSessionHasNoErrors();
        $second = (int) DB::table('passport_submissions')->max('id');
        $this->post('/passport/submissions/'.$second.'/submit', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->loginAs($d['admin']);
        $this->post('/passport/submissions/'.$second.'/decision', ['decision' => 'confirmed'])->assertSessionHasErrors('body');
        $this->post('/passport/submissions/'.$second.'/decision', ['decision' => 'confirmed', 'body' => 'Synthetic approved'])->assertSessionHasNoErrors();
        $p = DB::table('passport_periods')->where('id', $d['period'])->first();
        $this->assertTrue(app(PassportProgress::class)->summary($p, (int) $d['staff']->employee_id)['complete']);
        $this->assertDatabaseHas('passport_submissions', ['id' => $id, 'state' => 'rejected']);
        $this->assertDatabaseCount('evaluation_results', 0);
        $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(0, 0));
        $this->post('/passport/catalog/periods/'.$d['period'].'/transition', ['state' => 'closed', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/passport/catalog/periods/'.$d['period'].'/transition', ['state' => 'archived', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->loginAs($d['staff']);
        $this->post('/passport/submissions/'.$second.'/feedback', ['body' => 'Too late'])->assertStatus(409);
    }

    public function test_reminders_template_revisions_and_delivery_are_deduplicated(): void
    {
        $d = $this->setupPassport();
        $template = ['code' => 'passport_reminder', 'revision' => 0, 'subject' => 'Synthetic reminder', 'body' => 'Synthetic message', 'activate' => true, 'confirmed' => true];
        $this->post('/notifications/manage/templates', $template)->assertSessionHasNoErrors();
        $this->post('/notifications/manage/templates', $template)->assertSessionHasErrors('revision');
        $this->assertSame(0, app(ReminderService::class)->run());
        $this->travelTo(now('UTC')->setDate(2027, 1, 8)->setTime(12, 0));
        app(ReminderService::class)->run();
        app(ReminderService::class)->run();
        $this->assertSame(1, DB::table('notifications')->where('event_key', 'like', 'passport_reminder:%')->count());
        $delivery = (int) DB::table('notification_deliveries')->value('id');
        (new DeliverNotification($delivery))->handle();
        (new DeliverNotification($delivery))->handle();
        $this->assertDatabaseHas('notification_deliveries', ['id' => $delivery, 'state' => 'sent', 'attempt_count' => 1, 'provider_ref' => 'local-array-simulation']);
        $notice = (int) DB::table('notifications')->where('event_key', 'like', 'passport_reminder:%')->value('id');
        $this->loginAs($d['outside']);
        $this->post('/notifications/'.$notice.'/read')->assertNotFound();
        $this->post('/notifications/manage/templates', [...$template, 'revision' => 1])->assertForbidden();
        $this->loginAs($d['staff']);
        $this->withoutVite()->get('/notifications')->assertOk()->assertInertia(fn ($p) => $p->where('unread', 2));
        $this->post('/notifications/'.$notice.'/read')->assertRedirect('/notifications');
        $this->assertNotNull(DB::table('notifications')->where('id', $notice)->value('read_at'));
    }

    public function test_help_group_visibility_and_support_resolution(): void
    {
        $d = $this->setupPassport();
        $this->post('/support/articles', ['title' => 'Synthetic help', 'body' => 'Plain text help', 'group_ids' => [$d['group']], 'publish' => true])->assertSessionHasNoErrors();
        $this->loginAs($d['outside']);
        $this->withoutVite()->get('/support')->assertOk()->assertInertia(fn ($p) => $p->where('articles.total', 0));
        $this->loginAs($d['staff']);
        $this->get('/support')->assertOk()->assertInertia(fn ($p) => $p->where('articles.total', 1));
        $this->post('/support/feedback', ['body' => 'Synthetic support request'])->assertSessionHasNoErrors();
        $id = (int) DB::table('support_feedback')->value('id');
        $this->post('/support/feedback/'.$id.'/resolve')->assertForbidden();
        $this->loginAs($d['admin']);
        $this->post('/support/feedback/'.$id.'/resolve')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('support_feedback', ['id' => $id, 'state' => 'resolved']);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $d['staff']->id)->where('event_key', 'like', 'support_resolved:%')->count());
    }

    public function test_production_guard(): void
    {
        $this->get('/passport')->assertRedirect('/login');
        $this->app->detectEnvironment(fn () => 'production');
        foreach (['/passport', '/passport/catalog', '/notifications', '/support'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }
}
