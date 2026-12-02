<?php

use App\Modules\Identity\Application\BootstrapAdministrator;
use Illuminate\Support\Facades\Artisan;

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
