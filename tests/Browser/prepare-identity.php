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
});
