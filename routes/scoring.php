<?php

use App\Modules\Identity\Http\DevelopmentOnly;
use App\Modules\Identity\Http\RequireActiveSession;
use App\Modules\Scoring\Http\ResultController;
use App\Modules\Scoring\Http\RuleController;
use App\Modules\Workflow\Http\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware([DevelopmentOnly::class, 'auth', RequireActiveSession::class])->group(function () {
    Route::get('/scoring/rules', [RuleController::class, 'index']);
    Route::post('/scoring/rules', [RuleController::class, 'draft']);
    Route::patch('/scoring/rules/{rule}', [RuleController::class, 'draft'])->whereNumber('rule');
    Route::post('/scoring/rules/versions/{version}/publish', [RuleController::class, 'publish'])->whereNumber('version');
    Route::post('/scoring/rules/simulate', [RuleController::class, 'simulate'])->middleware('throttle:60,1');
    Route::get('/scoring/workflows', [WorkflowController::class, 'index']);
    Route::post('/scoring/workflows', [WorkflowController::class, 'draft']);
    Route::patch('/scoring/workflows/{template}', [WorkflowController::class, 'draft'])->whereNumber('template');
    Route::post('/scoring/workflows/versions/{version}/publish', [WorkflowController::class, 'publish'])->whereNumber('version');
    Route::get('/scoring/results', [ResultController::class, 'index']);
    Route::get('/scoring/results/export', [ResultController::class, 'export'])->middleware('throttle:10,1');
    Route::post('/scoring/results/preview', [ResultController::class, 'preview'])->middleware('throttle:60,1');
    Route::post('/scoring/results', [ResultController::class, 'calculate']);
    Route::get('/scoring/results/{result}', [ResultController::class, 'show'])->whereNumber('result');
    Route::post('/scoring/results/{result}/decision', [ResultController::class, 'decide'])->whereNumber('result');
    Route::post('/scoring/results/{result}/publish', [ResultController::class, 'publish'])->whereNumber('result');
    Route::post('/scoring/results/{result}/cancel', [ResultController::class, 'cancel'])->whereNumber('result');
});
