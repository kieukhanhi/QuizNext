<?php

use App\Modules\Evaluation\Http\EvaluationController;
use App\Modules\Identity\Http\DevelopmentOnly;
use App\Modules\Identity\Http\RequireActiveSession;
use Illuminate\Support\Facades\Route;

Route::middleware([DevelopmentOnly::class, 'auth', RequireActiveSession::class])->prefix('evaluations')->group(function () {
    Route::get('/', [EvaluationController::class, 'index']);
    Route::post('/', [EvaluationController::class, 'store']);
    Route::get('/{cycle}', [EvaluationController::class, 'show'])->whereNumber('cycle');
    Route::patch('/{cycle}', [EvaluationController::class, 'update'])->whereNumber('cycle');
    Route::post('/{cycle}/copy', [EvaluationController::class, 'copy'])->whereNumber('cycle');
    Route::post('/{cycle}/participants', [EvaluationController::class, 'enroll'])->whereNumber('cycle');
    Route::patch('/{cycle}/participants/{participant}', [EvaluationController::class, 'eligibility'])->whereNumber('cycle')->whereNumber('participant');
    Route::delete('/{cycle}/participants/{participant}', [EvaluationController::class, 'remove'])->whereNumber('cycle')->whereNumber('participant');
    Route::post('/{cycle}/transition', [EvaluationController::class, 'transition'])->whereNumber('cycle');
});
