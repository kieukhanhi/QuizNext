<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    private function csv(string $kind, string $content, bool $update = false): \Illuminate\Testing\TestResponse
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

    public function test_batch_rollback_and_permissions(): void
    {
        $this->csv('groups', "code,name,state,level\nG1,Group,active,1\n")->assertRedirect('/login');
        $this->admin();
        $this->csv('groups', "code,name,state,level\nG1,Group,active,1\nG2,Group,invalid,1\n")->assertSessionHasErrors('file');
        $this->assertDatabaseCount('employee_groups', 0);
        $this->csv('units', "code,name,state,parent_code\nU1,Unit,active,\nU2,Other,active,MISSING\n")->assertSessionHasErrors('file');
        $this->assertDatabaseCount('org_units', 0);
        $this->csv('categories', "code,name\nC1,Category\n")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('question_categories', ['code' => 'C1']);
        $this->csv('workflows', "code,name,steps\nW1,Workflow,\"[\"\"review\"\",\"\"approve\"\"]\"\n")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workflow_templates', ['code' => 'W1', 'state' => 'draft']);
        $this->csv('unknown', "code,name\nX,Test\n")->assertNotFound();
    }
}
