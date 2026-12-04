<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class CsvBatchTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        app(BootstrapAdministrator::class)->create('test-admin', 'synthetic-csv-passphrase');
        $user = User::query()->where('login', 'test-admin')->firstOrFail();
        $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    private function csv(string $kind, string $content, bool $update = false): TestResponse
    {
        return $this->post('/admin/csv/'.$kind, [
            'file' => UploadedFile::fake()->createWithContent('data.csv', $content),
            'confirmed' => true,
            'update_existing' => $update,
        ]);
    }

    public function test_catalog_employee_and_explicit_update(): void
    {
        $this->admin();
        $this->csv('groups', "\xEF\xBB\xBFcode,name,state,level\nG1,Group one,active,1\n")->assertSessionHasNoErrors();
        $this->csv('positions', "code,name,state\nP1,Position,active\n")->assertSessionHasNoErrors();
        $header = "code,full_name,employment_status,unit_code,position_code,group_code,location\n";
        $this->csv('employees', $header."E1,Employee One,active,,P1,G1,Local\n")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', ['code' => 'E1', 'full_name' => 'Employee One', 'location' => 'Local']);
        $this->csv('employees', $header."E1,Updated,active,,P1,G1,Local\n")->assertSessionHasErrors('file');
        $this->csv('employees', $header."E1,Updated,active,,P1,G1,Local\n", true)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseHas('employees', ['code' => 'E1', 'full_name' => 'Updated']);
    }

    public function test_manager_csv_redirects_to_separate_module(): void
    {
        $this->get('/admin/manager-links')->assertRedirect('/login');
        $this->admin();
        $this->csv('employees', "code,full_name,employment_status,unit_code,position_code,group_code,location\nE1,Synthetic Employee,active,,,,\nM1,Synthetic Manager,active,,,,\n")->assertSessionHasNoErrors();
        $this->csv('managers', "employee_code,manager_code,relation_type\nE1,M1,team_leader\n")->assertRedirect('/admin/manager-links')->assertSessionHasNoErrors();
        $this->withoutVite()->get('/admin/manager-links?search=Synthetic%20Manager')->assertOk()->assertInertia(fn ($p) => $p->where('links.total', 1)->where('links.data.0.employee_name', 'Synthetic Employee')->where('links.data.0.manager_name', 'Synthetic Manager'));
        $this->assertDatabaseCount('employee_manager_links', 1);
    }

    public function test_question_csv_preview_binds_selected_category_and_reports_count(): void
    {
        $this->admin();
        $this->post('/question-bank/categories', ['code' => 'C1', 'name' => 'Category one'])->assertSessionHasNoErrors();
        $this->post('/question-bank/categories', ['code' => 'C2', 'name' => 'Category two'])->assertSessionHasNoErrors();
        $first = (int) DB::table('question_categories')->where('code', 'C1')->value('id');
        $second = (int) DB::table('question_categories')->where('code', 'C2')->value('id');
        $content = "code,difficulty,prompt,option_a,option_b,option_c,option_d,correct\nQ1,easy,Sample,A,B,C,D,A\n";
        $preview = $this->postJson('/admin/csv/questions/preview', ['file' => UploadedFile::fake()->createWithContent('data.csv', $content), 'category_mode' => 'manual', 'category_id' => $first]);
        $preview->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.category_code', 'C1');
        $this->assertDatabaseCount('questions', 0);
        $input = ['confirmed' => true, 'update_existing' => false, 'center' => true, 'category_mode' => 'manual', 'category_id' => $second, 'digest' => $preview->json('digest')];
        $this->post('/admin/csv/questions', [...$input, 'file' => UploadedFile::fake()->createWithContent('data.csv', $content)])->assertSessionHasErrors('file');
        $this->post('/admin/csv/questions', [...$input, 'category_id' => $first, 'file' => UploadedFile::fake()->createWithContent('data.csv', $content)])->assertRedirect('/admin/import-center')->assertSessionHasNoErrors()->assertSessionHas('status', 'Nhập CSV thành công: 1 bản ghi đã được xử lý.');
        $this->assertDatabaseHas('question_versions', ['category_id' => $first]);
        $this->assertDatabaseCount('questions', 1);
    }

    public function test_center_preview_and_history(): void
    {
        $this->get('/admin/import-center')->assertRedirect('/login');
        $this->admin();
        $this->withoutVite()->get('/admin/import-center')->assertOk()->assertInertia(fn ($page) => $page->component('Admin/ImportCenter')->has('kinds', 20));
        $content = "code,name,state,level\nG1,Group,active,1\n";
        $preview = $this->postJson('/admin/csv/groups/preview', ['file' => UploadedFile::fake()->createWithContent('data.csv', $content)]);
        $preview->assertOk()->assertJsonPath('total', 1);
        $this->assertDatabaseCount('employee_groups', 0);
        $this->post('/admin/csv/groups', ['file' => UploadedFile::fake()->createWithContent('data.csv', $content), 'confirmed' => true, 'update_existing' => false, 'center' => true, 'digest' => str_repeat('0', 64)])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('employee_groups', 0);
        $this->post('/admin/csv/groups', ['file' => UploadedFile::fake()->createWithContent('data.csv', $content), 'confirmed' => true, 'update_existing' => false, 'center' => true, 'digest' => $preview->json('digest')])->assertRedirect('/admin/import-center')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('employee_groups', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.csv_batch_import', 'resource_type' => 'groups', 'resource_id' => '1']);
        $this->get('/admin/import-center')->assertOk()->assertInertia(fn ($page) => $page->where('counts.groups', 1)->has('history.data', 1));
    }

    public function test_csv_preview_and_import_have_independent_limits(): void
    {
        $this->admin();
        for ($i = 1; $i <= 6; $i++) {
            $content = "code,name,state,level\nG$i,Group $i,active,1\n";
            $preview = $this->postJson('/admin/csv/groups/preview', ['file' => UploadedFile::fake()->createWithContent('data.csv', $content)]);
            $preview->assertOk();
            $this->post('/admin/csv/groups', ['file' => UploadedFile::fake()->createWithContent('data.csv', $content), 'confirmed' => true, 'update_existing' => false, 'center' => true, 'digest' => $preview->json('digest')])->assertRedirect('/admin/import-center')->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('employee_groups', 6);
        for ($i = 0; $i < 24; $i++) {
            $this->postJson('/admin/csv/groups/preview', ['file' => UploadedFile::fake()->createWithContent('data.csv', "code,name,state,level\nG7,Group 7,active,1\n")])->assertOk();
        }
        $this->postJson('/admin/csv/groups/preview', ['file' => UploadedFile::fake()->createWithContent('data.csv', "code,name,state,level\nG7,Group 7,active,1\n")])->assertStatus(429)->assertJsonValidationErrors('file')->assertHeader('Retry-After');
        $this->csv('groups', "code,name,state,level\nG7,Group 7,active,1\n")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('employee_groups', 7);
        // A separate, stricter account-import bucket protects password re-checks.
        for ($i = 0; $i < 5; $i++) {
            $this->from('/admin/import-center')->csv('accounts', "employee_code,login,email,verified\nE1,user1,user1@example.test,1\n")->assertSessionHasErrors('current_password');
        }
        $this->from('/admin/import-center')->csv('accounts', "employee_code,login,email,verified\nE1,user1,user1@example.test,1\n")->assertRedirect('/admin/import-center')->assertSessionHasErrors('file')->assertHeader('Retry-After');
        $this->csv('groups', "code,name,state,level\nG8,Group 8,active,1\n")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('employee_groups', 8);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_batch_rollback_and_permissions(): void
    {
        $this->csv('groups', "code,name,state,level\nG1,Group,active,1\n")->assertRedirect('/login');
        $this->admin();
        $this->csv('groups', "code,name,state,level\nG1,Group,active,1\nG2,Group,invalid,1\n")->assertSessionHasErrors('file');
        $this->assertDatabaseCount('employee_groups', 0);
        $this->csv('units', "code,name,state,parent_code\nU1,Unit,active,\nU2,Other,active,MISSING\n")->assertSessionHasErrors('file');
        $this->assertDatabaseCount('org_units', 0);
        $this->csv('categories', "code,name\nC1,Category\n")->assertRedirect('/question-bank/categories')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('question_categories', ['code' => 'C1']);
        $this->csv('workflows', "code,name,steps\nW1,Workflow,\"[\"\"review\"\",\"\"approve\"\"]\"\n")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workflow_templates', ['code' => 'W1', 'state' => 'draft']);
        $this->csv('unknown', "code,name\nX,Test\n")->assertNotFound();
    }
}
