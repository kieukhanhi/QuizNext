<?php

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\ProductionWebAccess;
use App\Modules\Notification\Jobs\DeliverNotification;
use App\Modules\Passport\Application\ReminderService;
use App\Modules\Quiz\Application\AttemptService;
use App\Modules\Reporting\Application\ReportExport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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

Artisan::command('quiznext:bootstrap-production-admin', function (): int {
    if (! app(ProductionWebAccess::class)->productionBootstrapAllowed()) {
        $this->error('Production bootstrap is disabled or its security preconditions are not met.');

        return 1;
    }
    $this->warn('One-time setup only: target u3_quiznext_db on MariaDB. Never run against another database.');
    if (! $this->confirm('I have verified an empty QuizNext database and a recoverable backup?', false)) {
        return 1;
    }
    $login = (string) $this->ask('Administrator login (lowercase)');
    $password = (string) $this->secret('Unique password (15–128 characters)');
    $confirmation = (string) $this->secret('Confirm password');
    if ($password !== $confirmation) {
        $this->error('Passwords do not match.');

        return 1;
    }
    app(BootstrapAdministrator::class)->createProduction($login, $password);
    $this->info('Administrator created. Disable QUIZNEXT_ALLOW_PRODUCTION_BOOTSTRAP immediately.');

    return 0;
})->purpose('One-time manual bootstrap for an explicitly authorized production MariaDB database');

Artisan::command('quiznext:expire-attempts', function (): void {
    abort_unless(app()->environment('local', 'testing'), 403);
    $connection = config('database.default');
    abort_unless($connection === 'sqlite' && empty(config('database.connections.sqlite.url')) && config('database.connections.sqlite.database') === database_path('database.sqlite'), 403, 'Isolated local SQLite only.');
    $this->info('Expired: '.app(AttemptService::class)->expireDue());
})->purpose('Finalize overdue attempts on the isolated local SQLite database');

if (app()->environment('local')) {
    Schedule::command('quiznext:expire-attempts')->everyMinute()->withoutOverlapping();
}

Artisan::command('quiznext:passport-reminders', function (): void {
    abort_unless(app()->environment('local', 'testing') && config('database.default') === 'sqlite' && empty(config('database.connections.sqlite.url')) && config('database.connections.sqlite.database') === database_path('database.sqlite'), 403);
    $this->info('Eligible reminder targets: '.app(ReminderService::class)->run());
})->purpose('Generate deduplicated reminders on isolated local SQLite');

Artisan::command('quiznext:notification-dispatch', function (): void {
    abort_unless(app()->environment('local', 'testing') && config('database.default') === 'sqlite' && empty(config('database.connections.sqlite.url')) && config('database.connections.sqlite.database') === database_path('database.sqlite'), 403);
    DB::table('notification_deliveries')->where('state', 'sending')->where('updated_at', '<', now('UTC')->subMinutes(15))->update(['state' => 'unknown', 'last_error_code' => 'worker_interrupted', 'updated_at' => now('UTC')]);
    foreach (DB::table('notification_deliveries')->where('state', 'queued')->orderBy('id')->limit(100)->pluck('id') as $id) {
        DeliverNotification::dispatch((int) $id);
    }
    $this->info('Queued local simulation jobs.');
})->purpose('Dispatch local array-mail simulation jobs only');

if (app()->environment('local')) {
    Schedule::command('quiznext:passport-reminders')->hourly()->withoutOverlapping();
    Schedule::command('quiznext:notification-dispatch')->everyFiveMinutes()->withoutOverlapping();
}

Artisan::command('quiznext:report-prune', function (): void {
    abort_unless(app()->environment('local', 'testing') && config('database.default') === 'sqlite' && empty(config('database.connections.sqlite.url')) && config('database.connections.sqlite.database') === database_path('database.sqlite'), 403);
    $this->info('Expired exports: '.app(ReportExport::class)->prune());
})->purpose('Purge expired report files on isolated local SQLite');

if (app()->environment('local')) {
    Schedule::command('quiznext:report-prune')->hourly()->withoutOverlapping();
}
