<?php

use App\Modules\Identity\Application\RoleCatalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$path = config('database.connections.sqlite.database');
$root = getenv('RUNNER_TEMP');
$password = getenv('QUIZNEXT_BROWSER_PASSWORD');

if (getenv('CI') !== 'true' || ! $app->environment('testing') || config('database.default') !== 'sqlite' || ! empty(config('database.connections.sqlite.url')) || ! is_string($path) || ! is_string($root) || dirname($path) !== $root || ! preg_match('/^quiznext-browser-\d+-\d+\.sqlite$/D', basename($path)) || ! is_string($password) || strlen($password) < 32 || DB::table('users')->exists()) {
    throw new RuntimeException('Refusing browser fixture outside isolated CI.');
}

DB::transaction(function () use ($password): void {
    app(RoleCatalog::class)->install();
    $now = now('UTC');
    $id = DB::table('users')->insertGetId(['login' => 'browser-admin', 'password' => Hash::make($password), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $role = DB::table('roles')->where('code', 'system_admin')->value('id');
    DB::table('user_role_grants')->insert(['user_id' => $id, 'role_id' => $role, 'scope_type' => 'organization', 'scope_key' => 'organization:all', 'valid_from' => $now, 'created_at' => $now, 'updated_at' => $now]);

    $passportGroup = DB::table('employee_groups')->insertGetId(['code' => 'BROWSER-PASS-GROUP', 'name' => 'Synthetic passport group', 'state' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    $employee = DB::table('employees')->insertGetId(['code' => 'BROWSER-QUIZ', 'full_name' => 'Synthetic Quiz Employee', 'group_id' => $passportGroup, 'employment_status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    $user = DB::table('users')->insertGetId(['employee_id' => $employee, 'login' => 'browser-quiz', 'password' => Hash::make($password), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $role = DB::table('roles')->where('code', 'employee')->value('id');
    DB::table('user_role_grants')->insert(['user_id' => $user, 'role_id' => $role, 'scope_type' => 'self', 'scope_key' => 'self', 'valid_from' => $now, 'created_at' => $now, 'updated_at' => $now]);
    $start = $now->copy()->subDay()->startOfMinute();
    $end = $now->copy()->addDay()->startOfMinute();
    $window = ['starts_at' => $start->format('Y-m-d H:i:s.u'), 'ends_at' => $end->format('Y-m-d H:i:s.u')];
    $cycle = DB::table('evaluation_cycles')->insertGetId(['code' => 'BROWSER-QUIZ-CYCLE', 'name' => 'Synthetic Quiz Cycle', 'state' => 'active', ...$window, 'created_at' => $now, 'updated_at' => $now]);
    $version = DB::table('cycle_versions')->insertGetId(['cycle_id' => $cycle, 'revision' => 1, 'config' => json_encode([...$window, 'components' => ['knowledge' => $window, 'attitude' => $window, 'performance' => $window]], JSON_THROW_ON_ERROR), 'state' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('evaluation_participants')->insert(['cycle_id' => $cycle, 'cycle_version_id' => $version, 'employee_id' => $employee, 'scope_snapshot' => json_encode(['id' => $employee, 'code' => 'BROWSER-QUIZ', 'full_name' => 'Synthetic Quiz Employee', 'component_exemptions' => []], JSON_THROW_ON_ERROR), 'eligibility_state' => 'eligible', 'created_at' => $now, 'updated_at' => $now]);
    $category = DB::table('question_categories')->insertGetId(['code' => 'BROWSER-QUIZ-CAT', 'name' => 'Synthetic runtime topic', 'state' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    $question = DB::table('questions')->insertGetId(['code' => 'BROWSER-QUIZ-Q', 'state' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    $questionVersion = DB::table('question_versions')->insertGetId(['question_id' => $question, 'revision' => 1, 'category_id' => $category, 'difficulty' => 'easy', 'question_type' => 'single_choice', 'prompt' => 'Synthetic runtime question', 'state' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    foreach (['Synthetic option A', 'Synthetic option B'] as $i => $label) {
        DB::table('question_options')->insert(['question_version_id' => $questionVersion, 'ordinal' => $i + 1, 'label' => $label, 'is_correct' => $i === 0, 'created_at' => $now, 'updated_at' => $now]);
    }
    $exam = DB::table('exams')->insertGetId(['cycle_id' => $cycle, 'code' => 'BROWSER-QUIZ-EXAM', 'name' => 'Synthetic runtime exam', 'state' => 'published', 'created_at' => $now, 'updated_at' => $now]);
    $examVersion = DB::table('exam_versions')->insertGetId(['exam_id' => $exam, 'cycle_id' => $cycle, 'revision' => 1, 'duration_seconds' => 600, 'opens_at' => $window['starts_at'], 'closes_at' => $window['ends_at'], 'policy' => json_encode(['pools' => [['versions' => [$questionVersion], 'count' => 1]], 'grading' => 'single-choice-v1'], JSON_THROW_ON_ERROR), 'state' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('exam_rules')->insert(['exam_version_id' => $examVersion, 'category_id' => $category, 'difficulty' => 'easy', 'question_count' => 1, 'created_at' => $now, 'updated_at' => $now]);
});
