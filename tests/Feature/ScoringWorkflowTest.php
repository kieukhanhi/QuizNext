<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Modules\Scoring\Application\ScoreInputs;
use App\Modules\Scoring\Contracts\PublishedScoreSource;
use App\Modules\Scoring\Domain\LegacyReferences;
use App\Modules\Scoring\Domain\RuleDefinition;
use App\Modules\Scoring\Domain\ScoreCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ScoringWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-scoring-passphrase-only';

    private function loginAs(User $user): void
    {
        $user->refresh();
        $this->actingAs($user)->withSession(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
    }

    private function account(User $admin, string $login, string $role): User
    {
        $id = DB::table('employees')->insertGetId(['code' => strtoupper($login), 'full_name' => 'Synthetic '.$login, 'employment_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $user = User::query()->create(['employee_id' => $id, 'login' => $login, 'email' => $login.'@example.invalid', 'password' => Hash::make(self::PASSWORD), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1]);
        app(GrantService::class)->grant((int) $admin->id, (int) $user->id, $role, $role === 'manager' ? 'supervised' : ($role === 'employee' ? 'self' : 'organization'), null);

        return $user;
    }

    private function setupCycle(bool $all = false): array
    {
        $this->travelTo(now('UTC')->setDate(2027, 1, 2)->setTime(12, 0));
        app(BootstrapAdministrator::class)->create('scoring-admin', self::PASSWORD);
        $admin = User::query()->where('login', 'scoring-admin')->firstOrFail();
        $this->loginAs($admin);
        $hr = $this->account($admin, 'scoring-hr', 'hr');
        $manager = $this->account($admin, 'scoring-manager', 'manager');
        $staff = $this->account($admin, 'scoring-staff', 'employee');
        $outside = $this->account($admin, 'scoring-outside', 'employee');
        DB::table('employee_manager_links')->insert(['employee_id' => $staff->employee_id, 'manager_id' => $manager->employee_id, 'relation_type' => 'line_manager', 'valid_from' => now()->subDay(), 'source_quality' => 'verified', 'created_at' => now(), 'updated_at' => now()]);
        $window = ['starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-02-01T00:00'];
        $this->post('/evaluations', ['code' => 'SYN-SCORE', 'name' => 'Synthetic scoring cycle', ...$window, 'components' => $all ? ['performance' => $window, 'knowledge' => $window, 'attitude' => $window] : ['performance' => $window]])->assertSessionHasNoErrors();
        $cycle = (int) DB::table('evaluation_cycles')->where('code', 'SYN-SCORE')->value('id');
        $this->post('/evaluations/'.$cycle.'/participants', ['employee_ids' => [$staff->employee_id]])->assertSessionHasNoErrors();
        $participant = (int) DB::table('evaluation_participants')->where('cycle_id', $cycle)->value('id');
        $this->patch('/evaluations/'.$cycle.'/participants/'.$participant, ['eligibility_state' => 'eligible'])->assertSessionHasNoErrors();
        $this->post('/evaluations/'.$cycle.'/transition', ['state' => 'scheduled', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/evaluations/'.$cycle.'/transition', ['state' => 'active', 'confirmed' => true])->assertSessionHasNoErrors();

        return compact('admin', 'hr', 'manager', 'staff', 'outside', 'cycle', 'participant');
    }

    private function definition(): array
    {
        return ['kind' => 'weighted', 'weights' => ['performance' => 10000, 'knowledge' => 0, 'attitude' => 0, 'work' => 0], 'exemption' => 'block', 'retake' => 'explicit', 'attitude_basis' => 'actual', 'rounding' => ['knowledge' => 6, 'work' => 6, 'final' => 2, 'mode' => 'half_up'], 'ratings' => [['code' => 'LOW', 'label' => 'Synthetic low', 'lower' => null, 'attitude_lower' => null], ['code' => 'HIGH', 'label' => 'Synthetic high', 'lower' => 100, 'attitude_lower' => null]]];
    }

    private function configure(array $d, ?array $definition = null): array
    {
        $this->loginAs($d['admin']);
        $this->assertDatabaseCount('scoring_rules', 0);
        $bad = $this->definition();
        $bad['weights']['knowledge'] = 1;
        $this->post('/scoring/rules', ['code' => 'SYN-RULE', 'name' => 'Synthetic rule', 'definition' => $bad])->assertSessionHasErrors('weights');
        $this->post('/scoring/rules', ['code' => 'SYN-RULE', 'name' => 'Synthetic rule', 'definition' => $definition ?? $this->definition()])->assertSessionHasNoErrors();
        $rule = (int) DB::table('scoring_rule_versions')->value('id');
        $this->post('/scoring/workflows', ['code' => 'SYN-FLOW', 'name' => 'Synthetic workflow', 'steps' => ['review', 'approve']])->assertSessionHasNoErrors();
        $workflow = (int) DB::table('workflow_versions')->value('id');
        $confirmation = ['approval_reference' => 'Synthetic test policy only', 'confirmed' => true];
        $this->post('/scoring/rules/versions/'.$rule.'/publish', $confirmation)->assertForbidden();
        $this->post('/scoring/workflows/versions/'.$workflow.'/publish', $confirmation)->assertForbidden();
        $this->loginAs($d['hr']);
        $this->post('/scoring/rules/versions/'.$rule.'/publish', $confirmation)->assertSessionHasNoErrors();
        $this->post('/scoring/workflows/versions/'.$workflow.'/publish', $confirmation)->assertSessionHasNoErrors();

        return ['participant_id' => $d['participant'], 'rule_version_id' => $rule, 'workflow_version_id' => $workflow, 'revision' => 0, 'reason' => 'Synthetic calculation'];
    }

    public function test_legacy_reference_comparison_and_boundaries_without_persisting_rules(): void
    {
        $calc = app(ScoreCalculator::class);
        $validate = app(RuleDefinition::class);
        $refs = LegacyReferences::all();
        $a = $validate->validate($refs['legacy_list']);
        $b = $validate->validate($refs['legacy_detail']);
        $input = ['performance' => ['state' => 'ready', 'score' => '110'], 'knowledge' => ['state' => 'ready', 'score' => '90'], 'attitude' => ['state' => 'ready', 'score' => '300', 'maximum' => 360]];
        $x = $calc->calculate($a, $input);
        $y = $calc->calculate($b, $input);
        $this->assertSame('104.000000', $x['work_score']);
        $this->assertSame('98.000000', $x['final_score']);
        $this->assertSame('Strong Contribution', $x['rating_label']);
        $this->assertSame('106.000000', $y['work_score']);
        $this->assertNull($y['final_score']);
        $this->assertSame('Differentiated Impact', $y['rating_label']);
        foreach ([['50', 'NI'], ['50.000001', 'BE'], ['85', 'BE'], ['85.000001', 'E'], ['110', 'E'], ['110.000001', 'DI'], ['125', 'DI'], ['125.000001', 'EX']] as [$value, $expected]) {
            $case = ['performance' => ['state' => 'ready', 'score' => $value], 'knowledge' => ['state' => 'ready', 'score' => '100'], 'attitude' => ['state' => 'ready', 'score' => '120', 'maximum' => 360]];
            $matrix = $b;
            $matrix['weights']['performance'] = 10000;
            $matrix['weights']['knowledge'] = 0;
            $this->assertSame($expected, $calc->calculate($matrix, $case)['rating_code']);
        }
        $input['attitude'] = ['state' => 'ready', 'score' => '279', 'maximum' => 360];
        $this->assertSame('Effective', $calc->calculate($b, $input)['rating_label']);
        $input['attitude']['score'] = '280';
        $this->assertSame('Differentiated Impact', $calc->calculate($b, $input)['rating_label']);
        $input['knowledge'] = ['state' => 'missing'];
        $this->assertSame('incomplete', $calc->calculate($a, $input)['state']);
        $input['knowledge'] = ['state' => 'exempt'];
        $a['exemption'] = 'redistribute';
        $this->assertSame('110.000000', $calc->calculate($a, $input)['work_score']);
        $this->assertDatabaseCount('scoring_rules', 0);
    }

    public function test_explicit_rule_approval_canonical_result_revision_and_cycle_lock(): void
    {
        $d = $this->setupCycle();
        $input = $this->configure($d);
        $this->loginAs($d['admin']);
        $this->post('/performance', ['participant_id' => $d['participant'], 'revision' => 0, 'score' => '110.125', 'reason' => 'Synthetic score'])->assertSessionHasNoErrors();
        $source = (int) DB::table('performance_results')->value('id');
        $this->post('/performance/'.$source.'/approve', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/scoring/results', $input)->assertStatus(409);
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $url = '/evaluations/'.$d['cycle'].'/transition';
        $this->post($url, ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasErrors('state');
        $this->postJson('/scoring/results/preview', $input)->assertOk()->assertJsonPath('calculation.final_score', '110.130000');
        $this->assertDatabaseCount('evaluation_results', 0);
        $this->post('/scoring/results', $input)->assertSessionHasNoErrors();
        $id = (int) DB::table('evaluation_results')->value('id');
        $this->assertDatabaseHas('evaluation_results', ['id' => $id, 'state' => 'draft', 'rating_code' => 'HIGH']);
        $this->assertNull(app(PublishedScoreSource::class)->result($d['participant']));
        $this->post('/scoring/results', $input)->assertSessionHasErrors('revision');
        $this->post('/scoring/results/'.$id.'/publish', ['lock_version' => 1, 'confirmed' => true])->assertStatus(409);
        $this->loginAs($d['staff']);
        $this->get('/scoring/results/'.$id)->assertNotFound();
        $this->post('/scoring/results/'.$id.'/decision', ['lock_version' => 1, 'decision' => 'approve'])->assertForbidden();
        $this->loginAs($d['manager']);
        $this->withoutVite()->get('/scoring/results/'.$id)->assertOk()->assertInertia(fn ($p) => $p->where('canDecide', true));
        $this->post('/scoring/results/'.$id.'/decision', ['lock_version' => 1, 'decision' => 'approve'])->assertSessionHasNoErrors();
        $this->post('/scoring/results/'.$id.'/decision', ['lock_version' => 2, 'decision' => 'approve'])->assertForbidden();
        $this->loginAs($d['admin']);
        $this->post('/scoring/results/'.$id.'/decision', ['lock_version' => 2, 'decision' => 'approve'])->assertForbidden();
        $this->loginAs($d['hr']);
        $this->post('/scoring/results/'.$id.'/decision', ['lock_version' => 2, 'decision' => 'approve'])->assertSessionHasNoErrors();
        $this->post('/scoring/results/'.$id.'/publish', ['lock_version' => 3, 'confirmed' => true])->assertSessionHasNoErrors();
        $published = app(PublishedScoreSource::class)->result($d['participant']);
        $this->assertSame('110.130000', $published['final_score']);
        $this->assertSame('Synthetic high', $published['rating_label']);
        $this->loginAs($d['staff']);
        $this->get('/scoring/results')->assertOk()->assertInertia(fn ($p) => $p->where('results.total', 1)->where('results.data.0.final_score', '110.130000'));
        $this->get('/scoring/results/'.$id)->assertOk()->assertInertia(fn ($p) => $p->where('result.final_score', '110.130000')->where('result.reason', null)->has('workflow', 0));
        $csv = $this->get('/scoring/results/export?cycle_id='.$d['cycle'])->assertOk();
        $this->assertStringContainsString('110.130000,HIGH', $csv->streamedContent());
        $this->loginAs($d['outside']);
        $this->get('/scoring/results/'.$id)->assertNotFound();
        $this->loginAs($d['admin']);
        $this->post('/scoring/results', [...$input, 'revision' => 1, 'reason' => 'Synthetic correction'])->assertSessionHasNoErrors();
        $second = (int) DB::table('evaluation_results')->max('id');
        $this->assertSame($id, app(PublishedScoreSource::class)->result($d['participant'])['id']);
        $this->loginAs($d['manager']);
        $this->post('/scoring/results/'.$second.'/decision', ['lock_version' => 1, 'decision' => 'reject', 'reason' => 'Synthetic rejection'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_results', ['id' => $second, 'state' => 'superseded']);
        $this->assertSame($id, app(PublishedScoreSource::class)->result($d['participant'])['id']);
        $this->loginAs($d['admin']);
        $this->post($url, ['state' => 'completed', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('evaluation_cycles')->where('id', $d['cycle'])->value('locked_at'));
        $this->post('/scoring/results', [...$input, 'revision' => 2])->assertStatus(409);
        $this->post($url, ['state' => 'archived', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_cycles', ['id' => $d['cycle'], 'state' => 'archived']);
    }

    public function test_missing_data_is_not_zero_and_stale_inputs_require_new_revision(): void
    {
        $d = $this->setupCycle();
        $input = $this->configure($d);
        $this->loginAs($d['admin']);
        $this->post('/performance', ['participant_id' => $d['participant'], 'revision' => 0, 'score' => '100', 'reason' => 'Original'])->assertSessionHasNoErrors();
        $first = (int) DB::table('performance_results')->value('id');
        $this->post('/performance/'.$first.'/approve', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/performance', ['participant_id' => $d['participant'], 'revision' => 1, 'score' => '120', 'reason' => 'Correction'])->assertSessionHasNoErrors();
        $second = (int) DB::table('performance_results')->max('id');
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $this->post('/evaluations/'.$d['cycle'].'/transition', ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/scoring/results', $input)->assertSessionHasNoErrors();
        $id = (int) DB::table('evaluation_results')->value('id');
        $this->post('/performance/'.$second.'/approve', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->loginAs($d['manager']);
        $this->post('/scoring/results/'.$id.'/decision', ['lock_version' => 1, 'decision' => 'approve'])->assertSessionHasErrors('result');
        $this->assertDatabaseCount('workflow_actions', 0);
        $this->post('/scoring/results/'.$id.'/decision', ['lock_version' => 1, 'decision' => 'reject', 'reason' => 'Source changed'])->assertSessionHasNoErrors();
        $this->loginAs($d['admin']);
        $this->post('/scoring/results', [...$input, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_results', ['participant_id' => $d['participant'], 'revision' => 2, 'final_score' => 120, 'performance_result_id' => $second]);
    }

    public function test_no_approved_rule_and_incomplete_source_block_publication(): void
    {
        $d = $this->setupCycle();
        $input = $this->configure($d);
        $this->loginAs($d['admin']);
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $this->post('/evaluations/'.$d['cycle'].'/transition', ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->post('/scoring/results', [...$input, 'rule_version_id' => 999])->assertStatus(409);
        $this->post('/scoring/results', $input)->assertSessionHasNoErrors();
        $id = (int) DB::table('evaluation_results')->value('id');
        $this->assertDatabaseHas('evaluation_results', ['id' => $id, 'state' => 'incomplete', 'final_score' => null, 'rating_code' => null]);
        $this->assertDatabaseCount('workflow_instances', 0);
        $this->post('/scoring/results/'.$id.'/publish', ['lock_version' => 1, 'confirmed' => true])->assertStatus(409);
        $this->post('/scoring/results/'.$id.'/cancel', ['reason' => 'Missing source'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workflow_actions', ['decision' => 'cancel', 'reason' => 'Missing source']);
    }

    public function test_three_real_source_engines_and_explicit_retake_selection(): void
    {
        $d = $this->setupCycle(true);
        $rule = LegacyReferences::all()['legacy_list'];
        $input = $this->configure($d, $rule);
        $this->loginAs($d['admin']);
        $this->post('/question-bank/categories', ['code' => 'SYN-INTEGRATED', 'name' => 'Synthetic topic'])->assertSessionHasNoErrors();
        $category = (int) DB::table('question_categories')->value('id');
        foreach (['A', 'B'] as $key) {
            $this->post('/question-bank', ['code' => 'SYN-Q-'.$key, 'category_id' => $category, 'difficulty' => 'easy', 'prompt' => 'Synthetic question '.$key, 'options' => ['Yes', 'No'], 'correct' => 0])->assertSessionHasNoErrors();
        }
        $this->post('/quiz/exams', ['cycle_id' => $d['cycle'], 'code' => 'SYN-INTEGRATED-EXAM', 'name' => 'Synthetic exam', 'duration_minutes' => 10, 'opens_at' => '2027-01-02T00:00', 'closes_at' => '2027-01-03T00:00', 'rules' => [['category_id' => $category, 'difficulty' => 'easy', 'question_count' => 2]], 'confirmed' => true])->assertSessionHasNoErrors();
        $exam = (int) DB::table('exam_versions')->value('id');
        $this->loginAs($d['staff']);
        $start = ['participant_id' => $d['participant'], 'exam_version_id' => $exam];
        $this->post('/quiz/start', $start)->assertRedirect();
        $first = (int) DB::table('exam_attempts')->max('id');
        foreach (DB::table('attempt_questions')->where('attempt_id', $first)->pluck('id') as $question) {
            $option = (int) DB::table('attempt_options')->where('attempt_question_id', $question)->where('is_correct', true)->value('id');
            $this->patchJson('/quiz/attempts/'.$first.'/answer', ['question_id' => (int) $question, 'option_id' => $option, 'answer_version' => 1])->assertOk();
        }
        $this->post('/quiz/attempts/'.$first.'/submit')->assertRedirect();
        $this->loginAs($d['admin']);
        $this->post('/quiz/exams/attempts/'.$first.'/retake', ['reason' => 'Synthetic retake'])->assertSessionHasNoErrors();
        $this->loginAs($d['staff']);
        $this->post('/quiz/start', $start)->assertRedirect();
        $second = (int) DB::table('exam_attempts')->max('id');
        $question = (int) DB::table('attempt_questions')->where('attempt_id', $second)->value('id');
        $option = (int) DB::table('attempt_options')->where('attempt_question_id', $question)->where('is_correct', true)->value('id');
        $this->patchJson('/quiz/attempts/'.$second.'/answer', ['question_id' => $question, 'option_id' => $option, 'answer_version' => 1])->assertOk();
        $this->post('/quiz/attempts/'.$second.'/submit')->assertRedirect();
        $this->loginAs($d['admin']);
        $this->post('/assessment/templates', ['code' => 'SYN-INTEGRATED-ATT', 'name' => 'Synthetic template', 'criteria' => [['prompt' => 'Synthetic criterion', 'weight' => 1, 'scale' => [['value' => 0, 'label' => 'Low'], ['value' => 300, 'label' => 'High'], ['value' => 360, 'label' => 'Maximum']]]], 'confirmed' => true])->assertSessionHasNoErrors();
        $template = (int) DB::table('assessment_template_versions')->value('id');
        $this->post('/assessment/assign', ['participant_id' => $d['participant'], 'template_version_id' => $template, 'reviewer_id' => $d['manager']->id])->assertSessionHasNoErrors();
        $assessment = (int) DB::table('assessments')->value('id');
        $answer = (int) DB::table('assessment_answers')->where('assessment_id', $assessment)->value('id');
        $this->loginAs($d['manager']);
        $this->patch('/assessment/'.$assessment, ['lock_version' => 1, 'answers' => [['id' => $answer, 'value' => 300]], 'submit_review' => true])->assertSessionHasNoErrors();
        $this->loginAs($d['admin']);
        $this->post('/assessment/'.$assessment.'/decision', ['decision' => 'approved', 'lock_version' => 2])->assertSessionHasNoErrors();
        $this->post('/performance', ['participant_id' => $d['participant'], 'revision' => 0, 'score' => '110', 'reason' => 'Synthetic performance'])->assertSessionHasNoErrors();
        $performance = (int) DB::table('performance_results')->value('id');
        $this->post('/performance/'.$performance.'/approve', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->travelTo(now('UTC')->setDate(2027, 2, 1)->setTime(0, 0));
        $this->post('/evaluations/'.$d['cycle'].'/transition', ['state' => 'reviewing', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->postJson('/scoring/results/preview', $input)->assertOk()->assertJsonPath('calculation.state', 'incomplete');
        foreach ([$first, $second] as $attempt) {
            $this->post('/quiz/exams/attempts/'.$attempt.'/release')->assertRedirect();
        }
        $firstResult = (int) DB::table('knowledge_results')->where('attempt_id', $first)->value('id');
        $secondResult = (int) DB::table('knowledge_results')->where('attempt_id', $second)->value('id');
        $this->postJson('/scoring/results/preview', $input)->assertOk()->assertJsonPath('calculation.state', 'incomplete')->assertJsonCount(2, 'source.knowledge.available');
        $this->postJson('/scoring/results/preview', [...$input, 'knowledge_result_id' => 999])->assertUnprocessable();
        $this->postJson('/scoring/results/preview', [...$input, 'knowledge_result_id' => $secondResult])->assertOk()->assertJsonPath('calculation.work_score', '92.000000')->assertJsonPath('calculation.final_score', '89.000000')->assertJsonPath('calculation.rating_label', 'Progressing');
        $context = ['components' => ['knowledge', 'attitude', 'performance'], 'exemptions' => []];
        $sources = app(ScoreInputs::class);
        $this->assertSame($firstResult, $sources->collect($d['participant'], $context, [...$rule, 'retake' => 'best'], null)['knowledge']['id']);
        $this->assertSame($secondResult, $sources->collect($d['participant'], $context, [...$rule, 'retake' => 'latest'], null)['knowledge']['id']);
        $this->post('/scoring/results', [...$input, 'knowledge_result_id' => $secondResult])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_results', ['participant_id' => $d['participant'], 'knowledge_result_id' => $secondResult, 'assessment_id' => $assessment, 'performance_result_id' => $performance, 'final_score' => 89, 'rating_code' => 'P']);
    }

    public function test_production_guard(): void
    {
        $this->get('/scoring/rules')->assertRedirect('/login');
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/scoring/rules')->assertNotFound();
        $this->get('/scoring/results')->assertNotFound();
    }
}
