<?php

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Quiz\Application\AttemptService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('quiznext:core-check', function (): void {
    $this->info('QuizNext phase 05 foundation');
    $this->info('Module providers: '.count(config('quiznext.providers', [])));
    $this->line('This command does not connect to or modify any database.');
})->purpose('Check the QuizNext module registry without database access');

Artisan::command('quiznext:bootstrap-admin', function (): void {
    if (! app()->environment('local', 'testing')) {
        $this->error('Only available in local/testing.');

        return;
    }
    $this->warn('Only use a fresh isolated QuizNext database. No default account is created.');
    if (! $this->confirm('Confirmed isolated database?', false)) {
        return;
    }
    $login = (string) $this->ask('Login (lowercase)');
    $password = (string) $this->secret('Password (15+ characters)');
    $confirmation = (string) $this->secret('Confirm password');
    if ($password !== $confirmation) {
        $this->error('Passwords do not match.');

        return;
    }
    app(BootstrapAdministrator::class)->create($login, $password);
    $this->info('Administrator created.');
})->purpose('Bootstrap a single administrator on an empty local identity database');


Artisan::command('quiznext:expire-attempts', function (): void {
    abort_unless(app()->environment('local', 'testing'), 403);
    $connection = config('database.default');
    abort_unless($connection === 'sqlite' && empty(config('database.connections.sqlite.url')) && config('database.connections.sqlite.database') === database_path('database.sqlite'), 403, 'Isolated local SQLite only.');
    $this->info('Expired: '.app(AttemptService::class)->expireDue());
})->purpose('Finalize overdue attempts on the isolated local SQLite database');

if (app()->environment('local')) {
    Schedule::command('quiznext:expire-attempts')->everyMinute()->withoutOverlapping();
}
