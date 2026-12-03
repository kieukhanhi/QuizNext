<?php

use App\Modules\Assessment\Http\AssessmentController;
use App\Modules\Identity\Http\DevelopmentOnly;
use App\Modules\Identity\Http\RequireActiveSession;
use App\Modules\Performance\Http\PerformanceController;
use Illuminate\Support\Facades\Route;

Route::middleware([DevelopmentOnly::class, 'auth', RequireActiveSession::class])->group(function () {
    Route::get('/assessment/templates', [AssessmentController::class, 'templates']);
    Route::post('/assessment/templates', [AssessmentController::class, 'publish']);
    Route::patch('/assessment/templates/{template}', [AssessmentController::class, 'publish'])->whereNumber('template');
    Route::get('/assessment', [AssessmentController::class, 'index']);
    Route::post('/assessment/assign', [AssessmentController::class, 'assign']);
    Route::get('/assessment/{assessment}', [AssessmentController::class, 'show'])->whereNumber('assessment');
    Route::patch('/assessment/{assessment}', [AssessmentController::class, 'save'])->whereNumber('assessment');
    Route::post('/assessment/{assessment}/decision', [AssessmentController::class, 'decide'])->whereNumber('assessment');
    Route::get('/performance', [PerformanceController::class, 'index']);
    Route::post('/performance', [PerformanceController::class, 'record']);
    Route::post('/performance/import/preview', [PerformanceController::class, 'preview'])->middleware('throttle:15,1');
    Route::post('/performance/import', [PerformanceController::class, 'import'])->middleware('throttle:5,1');
    Route::post('/performance/{result}/approve', [PerformanceController::class, 'approve'])->whereNumber('result');
});
