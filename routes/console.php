<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('quiznext:core-check', function (): void {
    $this->info('QuizNext phase 05 foundation');
    $this->info('Module providers: '.count(config('quiznext.providers', [])));
    $this->line('This command does not connect to or modify any database.');
})->purpose('Check the QuizNext module registry without database access');
