<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Modules\QuestionBank\Contracts\QuestionPool;
use App\Modules\Quiz\Application\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class QuizEngineTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-quiz-passphrase-only';

    private function admin(): User
    {
        app(BootstrapAdministrator::class)->create('quiz-admin', self::PASSWORD);

        return User::query()->where('login', 'quiz-admin')->firstOrFail();
    }

    private function loginAs(User $user): void
    {
        $user->refresh();
        $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    private function question(int $category, string $code = 'Q-001'): array
    {
        return ['code' => $code, 'category_id' => $category, 'difficulty' => 'easy', 'prompt' => 'Synthetic question '.$code, 'options' => ['Alpha', 'Beta', 'Gamma', 'Delta'], 'correct' => 0];
    }

    private function category(): int
    {
        $this->post('/question-bank/categories', ['code' => 'SYN-CAT', 'name' => 'Synthetic category'])->assertSessionHasNoErrors();

        return (int) DB::table('question_categories')->where('code', 'SYN-CAT')->value('id');
    }

    /** @return array{admin:User,employee:User,other:User,participant:int,other_participant:int,cycle:int,version:int,category:int,exam:array} */
    private function setupExam(bool $publish = true): array
    {
        $this->travelTo(now('UTC')->setDate(2027, 1, 2)->setTime(12, 0));
        $admin = $this->admin();
        $this->loginAs($admin);
        $category = $this->category();
        $this->post('/question-bank', $this->question($category))->assertSessionHasNoErrors();
        $this->post('/question-bank', $this->question($category, 'Q-002'))->assertSessionHasNoErrors();
        $this->post('/evaluations', ['code' => 'SYN-QUIZ', 'name' => 'Synthetic evaluation', 'starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-02-01T00:00', 'components' => ['knowledge' => ['starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-02-01T00:00']]])->assertSessionHasNoErrors();
        $cycle = (int) DB::table('evaluation_cycles')->where('code', 'SYN-QUIZ')->value('id');
        $ids = [];
        $users = [];
        foreach (['staff-a', 'staff-b'] as $login) {
            $id = (int) DB::table('employees')->insertGetId(['code' => strtoupper($login), 'full_name' => 'Synthetic '.$login, 'employment_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $ids[] = $id;
            $user = User::query()->create(['employee_id' => $id, 'login' => $login, 'email' => $login.'@example.invalid', 'password' => Hash::make(self::PASSWORD), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1]);
            app(GrantService::class)->grant((int) $admin->id, (int) $user->id, 'employee', 'self', null);
            $users[] = $user;
        }
        $this->post('/evaluations/'.$cycle.'/participants', ['employee_ids' => $ids])->assertSessionHasNoErrors();
        $participants = DB::table('evaluation_participants')->where('cycle_id', $cycle)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($participants as $participant) {
            $this->patch('/evaluations/'.$cycle.'/participants/'.$participant, ['eligibility_state' => 'eligible'])->assertSessionHasNoErrors();
        }
        $this->post('/evaluations/'.$cycle.'/transition', ['state' => 'scheduled', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/evaluations/'.$cycle.'/transition', ['state' => 'active', 'confirmed' => true])->assertSessionHasNoErrors();
        $exam = ['cycle_id' => $cycle, 'code' => 'SYN-EXAM', 'name' => 'Synthetic exam', 'duration_minutes' => 10, 'opens_at' => '2027-01-02T00:00', 'closes_at' => '2027-01-03T00:00', 'rules' => [['category_id' => $category, 'difficulty' => 'easy', 'question_count' => 2]], 'confirmed' => true];
        if ($publish) {
            $bad = $exam;
            $bad['rules'][0]['question_count'] = 3;
            $this->post('/quiz/exams', $bad)->assertSessionHasErrors('rules');
            $this->post('/quiz/exams', $exam)->assertSessionHasNoErrors();
            $this->post('/quiz/exams', [...$exam, 'code' => 'OVERLAP'])->assertSessionHasErrors('group_id');
        }

        return ['admin' => $admin, 'employee' => $users[0], 'other' => $users[1], 'participant' => $participants[0], 'other_participant' => $participants[1], 'cycle' => $cycle, 'version' => (int) DB::table('exam_versions')->where('cycle_id', $cycle)->value('id'), 'category' => $category, 'exam' => $exam];
    }

    private function start(array $data): int
    {
        $this->loginAs($data['employee']);
        $this->post('/quiz/start', ['participant_id' => $data['participant'], 'exam_version_id' => $data['version']])->assertRedirect();
        $id = (int) DB::table('exam_attempts')->where('participant_id', $data['participant'])->max('id');
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function test_category_edit_and_deactivate_preserve_question_links(): void
    {
        $this->loginAs($this->admin());
        $category = $this->category();
        $this->post('/question-bank', $this->question($category))->assertSessionHasNoErrors();
        $this->post('/question-bank/categories', ['code' => 'OTHER', 'name' => 'Other category'])->assertSessionHasNoErrors();
        $url = '/question-bank/categories/'.$category;
        $this->patch($url, ['code' => 'OTHER', 'name' => 'Duplicate', 'state' => 'active'])->assertSessionHasErrors('code');
        $this->patch($url, ['code' => 'SYN-CAT-2', 'name' => 'Updated category', 'state' => 'invalid'])->assertSessionHasErrors('state');
        $this->patch($url, ['code' => 'SYN-CAT-2', 'name' => 'Updated category', 'state' => 'inactive'])->assertRedirect('/question-bank/categories')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('question_categories', ['id' => $category, 'code' => 'SYN-CAT-2', 'name' => 'Updated category', 'state' => 'inactive']);
        $this->assertDatabaseHas('question_versions', ['category_id' => $category, 'revision' => 1]);
        $this->assertSame([], app(QuestionPool::class)->eligibleVersions($category, 'easy', null));
        $this->post('/question-bank', $this->question($category, 'Q-NEW'))->assertSessionHasErrors('category_id');
        $this->patch($url, ['code' => 'SYN-CAT-2', 'name' => 'Updated category', 'state' => 'active'])->assertSessionHasNoErrors();
        $this->assertCount(1, app(QuestionPool::class)->eligibleVersions($category, 'easy', null));
        $this->assertDatabaseHas('audit_logs', ['action' => 'question_bank.category_update', 'resource_id' => (string) $category]);
        $this->assertDatabaseCount('question_categories', 2);
        $this->withoutVite()->get('/question-bank/categories?search=SYN-CAT-2')->assertOk()->assertInertia(fn ($p) => $p->component('Quiz/Categories')->where('categories.total', 1)->where('categories.data.0.question_count', 1));
        $this->get('/question-bank?category_id='.$category)->assertOk()->assertInertia(fn ($p) => $p->component('Quiz/Bank')->where('questions.total', 1)->where('questions.data.0.category_name', 'Updated category'));
        $other = (int) DB::table('question_categories')->where('code', 'OTHER')->value('id');
        $this->get('/question-bank?category_id='.$other)->assertOk()->assertInertia(fn ($p) => $p->where('questions.total', 0));
    }

    public function test_question_csv_category_modes(): void
    {
        $this->loginAs($this->admin());
        $id = $this->category();
        $header = "code,category_code,difficulty,prompt,option_a,option_b,option_c,option_d,correct\n";
        $this->post('/question-bank/import', ['csv' => $header."Q-CODE,SYN-CAT,easy,Sample,A,B,C,D,A\n"])->assertSessionHasNoErrors();
        $manual = "code,difficulty,prompt,option_a,option_b,option_c,option_d,correct\nQ-MANUAL,medium,Sample,A,B,C,D,B\n";
        $this->post('/question-bank/import', ['csv' => $manual, 'category_mode' => 'manual', 'category_id' => $id])->assertSessionHasNoErrors();
        $this->post('/question-bank/import', ['csv' => $header."Q-BAD,MISSING,easy,Sample,A,B,C,D,A\n", 'category_mode' => 'manual', 'category_id' => $id])->assertSessionHasErrors('csv');
        $this->post('/question-bank/import', ['csv' => $header."Q-BAD,SYN-CAT,,Sample,A,B,C,D,A\n"])->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('questions', 2);
        $this->assertDatabaseCount('question_versions', 2);
        $this->assertSame(2, DB::table('question_versions')->where('category_id', $id)->count());
    }

    public function test_question_revision_and_import_atomicity(): void
    {
        $this->loginAs($this->admin());
        $category = $this->category();
        $this->post('/question-bank', $this->question($category))->assertSessionHasNoErrors();
        $q = (int) DB::table('questions')->where('code', 'Q-001')->value('id');
        $this->patch('/question-bank/'.$q, [...$this->question($category), 'revision' => 1, 'prompt' => 'Synthetic revision'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('question_versions', ['question_id' => $q, 'revision' => 1, 'state' => 'retired']);
        $this->patch('/question-bank/'.$q, [...$this->question($category), 'revision' => 1])->assertSessionHasErrors('revision');
        $csv = "code,category_id,difficulty,prompt,option_a,option_b,option_c,option_d,correct\nIMPORT-1,$category,easy,Sample,A,B,C,D,A\nQ-001,$category,easy,Duplicate,A,B,C,D,A";
        $this->post('/question-bank/import', ['csv' => $csv])->assertSessionHasErrors();
        $this->assertDatabaseMissing('questions', ['code' => 'IMPORT-1']);
        $this->post('/question-bank/import', ['csv' => explode("\nQ-001", $csv)[0]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('questions', ['code' => 'IMPORT-1']);
    }

    public function test_snapshot_autosave_scope_idempotent_submit_and_retake(): void
    {
        $d = $this->setupExam();
        $q = (int) DB::table('questions')->where('code', 'Q-001')->value('id');
        $this->patch('/question-bank/'.$q, [...$this->question($d['category']), 'revision' => 1, 'prompt' => 'Changed after exam publication'])->assertSessionHasNoErrors();
        $attempt = $this->start($d);
        $this->assertSame($attempt, $this->start($d));
        $this->assertDatabaseCount('exam_attempts', 1);
        $this->assertDatabaseMissing('attempt_questions', ['attempt_id' => $attempt, 'prompt' => 'Changed after exam publication']);
        $this->withoutVite()->get('/quiz/attempts/'.$attempt)->assertOk()->assertInertia(fn ($p) => $p->component('Quiz/Attempt')->has('questions', 2)->missing('questions.0.options.0.is_correct')->where('result', null));
        $questions = DB::table('attempt_questions')->where('attempt_id', $attempt)->orderBy('id')->pluck('id')->all();
        $option = (int) DB::table('attempt_options')->where('attempt_question_id', $questions[0])->where('is_correct', true)->value('id');
        $wrong = (int) DB::table('attempt_options')->where('attempt_question_id', $questions[0])->where('is_correct', false)->value('id');
        $foreign = (int) DB::table('attempt_options')->where('attempt_question_id', $questions[1])->value('id');
        $url = '/quiz/attempts/'.$attempt.'/answer';
        $payload = ['question_id' => $questions[0], 'option_id' => $option, 'answer_version' => 1];
        $this->patchJson($url, [...$payload, 'option_id' => $foreign])->assertUnprocessable();
        $this->patchJson($url, $payload)->assertOk()->assertJsonPath('answer_version', 2);
        $this->patchJson($url, $payload)->assertOk()->assertJsonPath('answer_version', 2);
        $this->patchJson($url, [...$payload, 'option_id' => $wrong])->assertStatus(409);
        $this->get('/quiz/attempts/'.$attempt)->assertOk()->assertInertia(fn ($p) => $p->where('questions.0.selected_option_id', $option));
        $this->loginAs($d['other']);
        $this->get('/quiz/attempts/'.$attempt)->assertNotFound();
        $this->patchJson($url, $payload)->assertNotFound();
        $this->post('/quiz/start', ['participant_id' => $d['participant'], 'exam_version_id' => $d['version']])->assertNotFound();
        $this->get('/question-bank')->assertForbidden();
        $this->get('/question-bank/categories')->assertForbidden();
        $this->loginAs($d['employee']);
        $this->post('/quiz/attempts/'.$attempt.'/submit')->assertRedirect();
        $this->post('/quiz/attempts/'.$attempt.'/submit')->assertRedirect();
        $this->assertDatabaseCount('knowledge_results', 1);
        $this->assertDatabaseHas('knowledge_results', ['attempt_id' => $attempt, 'correct_count' => 1, 'question_count' => 2]);
        $this->patchJson($url, [...$payload, 'answer_version' => 2])->assertStatus(409);
        $this->post('/quiz/start', ['participant_id' => $d['participant'], 'exam_version_id' => $d['version']])->assertStatus(409);
        $this->loginAs($d['admin']);
        $this->post('/quiz/exams/attempts/'.$attempt.'/release')->assertStatus(409);
        $this->post('/quiz/exams/attempts/'.$attempt.'/retake', ['reason' => 'Synthetic authorization'])->assertSessionHasNoErrors();
        $second = $this->start($d);
        $this->assertNotSame($attempt, $second);
        $this->assertDatabaseHas('retake_grants', ['prior_attempt_id' => $attempt, 'consumed_attempt_id' => $second, 'state' => 'consumed']);
        $this->assertDatabaseHas('knowledge_results', ['attempt_id' => $attempt, 'correct_count' => 1]);
    }

    public function test_deadline_expiry_and_release(): void
    {
        $d = $this->setupExam();
        $attempt = $this->start($d);
        $deadline = DB::table('exam_attempts')->where('id', $attempt)->value('deadline_at');
        $this->assertStringStartsWith('2027-01-02 12:10:00', (string) $deadline);
        $this->travelTo(now('UTC')->setDate(2027, 1, 2)->setTime(12, 10));
        $q = (int) DB::table('attempt_questions')->where('attempt_id', $attempt)->value('id');
        $this->patchJson('/quiz/attempts/'.$attempt.'/answer', ['question_id' => $q, 'option_id' => null, 'answer_version' => 1])->assertStatus(409);
        $this->assertSame(1, app(AttemptService::class)->expireDue());
        $this->assertSame(0, app(AttemptService::class)->expireDue());
        $this->assertDatabaseHas('exam_attempts', ['id' => $attempt, 'state' => 'expired']);
        $this->assertDatabaseHas('knowledge_results', ['attempt_id' => $attempt, 'correct_count' => 0]);
        $this->travelTo(now('UTC')->setDate(2027, 1, 3)->setTime(0, 0));
        $this->loginAs($d['admin']);
        $this->post('/quiz/exams/attempts/'.$attempt.'/release')->assertRedirect();
        $this->loginAs($d['employee']);
        $this->withoutVite()->get('/quiz/attempts/'.$attempt)->assertOk()->assertInertia(fn ($p) => $p->where('attempt.state', 'published')->where('result.correct_count', 0)->missing('questions.0.options.0.is_correct'));
    }

    public function test_guest_and_production_guard(): void
    {
        $this->get('/quiz')->assertRedirect('/login');
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/quiz')->assertNotFound();
        $this->get('/question-bank')->assertNotFound();
    }

    public function test_draft_preview_group_pool_revision_and_publication(): void
    {
        $d = $this->setupExam(false);
        $group = DB::table('employee_groups')->insertGetId(['code' => 'SYN-GROUP', 'name' => 'Synthetic group', 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/question-bank', [...$this->question($d['category'], 'Q-GROUP'), 'group_id' => $group])->assertSessionHasNoErrors();
        $draft = $d['exam'];
        $draft['rules'][0]['question_count'] = 3;
        $this->post('/quiz/exams', [...$draft, 'mode' => 'draft', 'confirmed' => false])->assertSessionHasNoErrors();
        $exam = (int) DB::table('exams')->where('code', 'SYN-EXAM')->value('id');
        $this->withoutVite()->get('/quiz/exams/'.$exam)->assertOk()->assertInertia(fn ($p) => $p->component('Quiz/ExamPreview')->where('samples.0.available', 2)->where('samples.0.required', 3));
        $this->patch('/quiz/exams/'.$exam, [...$draft, 'revision' => 1])->assertSessionHasErrors('rules');
        $this->patch('/quiz/exams/'.$exam, [...$draft, 'group_id' => $group, 'revision' => 1, 'mode' => 'draft'])->assertSessionHasNoErrors();
        $this->get('/quiz/exams/'.$exam)->assertOk()->assertInertia(fn ($p) => $p->where('revision', 2)->where('samples.0.available', 3));
        $this->patch('/quiz/exams/'.$exam, [...$draft, 'group_id' => $group, 'revision' => 1])->assertSessionHasErrors('revision');
        $this->patch('/quiz/exams/'.$exam, [...$draft, 'group_id' => $group, 'revision' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exam_versions', ['exam_id' => $exam, 'revision' => 3, 'state' => 'published']);
        $this->assertDatabaseHas('exam_versions', ['exam_id' => $exam, 'revision' => 1, 'state' => 'retired']);
        $this->patch('/quiz/exams/'.$exam, [...$draft, 'group_id' => $group, 'revision' => 3])->assertStatus(409);
        $version = (int) DB::table('exam_versions')->where('exam_id', $exam)->where('state', 'published')->value('id');
        $this->loginAs($d['employee']);
        $this->get('/quiz/exams/'.$exam)->assertForbidden();
        $this->post('/quiz/start', ['participant_id' => $d['participant'], 'exam_version_id' => $version])->assertForbidden();
    }

    public function test_private_image_snapshot_and_authorization(): void
    {
        Storage::fake('quiz_images');
        $d = $this->setupExam(false);
        $this->post('/question-bank/images', ['image' => UploadedFile::fake()->createWithContent('bad.png', '<svg>not raster</svg>')])->assertSessionHasErrors('image');
        $this->post('/question-bank/images', ['image' => UploadedFile::fake()->image('synthetic.png', 32, 32)])->assertSessionHasNoErrors();
        $file = DB::table('stored_files')->where('mime_type', 'image/png')->first();
        $this->assertNotNull($file);
        Storage::disk('quiz_images')->assertExists($file->storage_key);
        $this->get('/question-bank/images/'.$file->id)->assertOk()->assertHeader('Content-Type', 'image/png');
        $question = (int) DB::table('questions')->where('code', 'Q-001')->value('id');
        $this->patch('/question-bank/'.$question, [...$this->question($d['category']), 'revision' => 1, 'prompt_file_id' => $file->id])->assertSessionHasNoErrors();
        $this->post('/quiz/exams', $d['exam'])->assertSessionHasNoErrors();
        $d['version'] = (int) DB::table('exam_versions')->where('cycle_id', $d['cycle'])->where('state', 'published')->value('id');
        $attempt = $this->start($d);
        $q = (int) DB::table('attempt_questions')->where('attempt_id', $attempt)->where('prompt_file_id', $file->id)->value('id');
        $this->assertGreaterThan(0, $q);
        $url = '/quiz/attempts/'.$attempt.'/images/'.$q;
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/question-bank/images/'.$file->id)->assertForbidden();
        $this->loginAs($d['other']);
        $this->get($url)->assertNotFound();
    }

    public function test_unfinalized_attempt_blocks_cycle_lock(): void
    {
        $d = $this->setupExam();
        $attempt = $this->start($d);
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $this->loginAs($d['admin']);
        $url = '/evaluations/'.$d['cycle'].'/transition';
        $this->post($url, ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->assertSame(1, app(AttemptService::class)->expireDue());
        $this->assertDatabaseHas('exam_attempts', ['id' => $attempt, 'state' => 'expired']);
        // Upstream pending rows are resolved, but Phase 11 still requires published aggregate results.
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->assertDatabaseHas('evaluation_cycles', ['id' => $d['cycle'], 'state' => 'reviewing', 'locked_at' => null]);
    }
}
