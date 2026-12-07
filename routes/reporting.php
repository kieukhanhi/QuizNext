<?php

use App\Modules\Identity\Http\DevelopmentOnly;
use App\Modules\Identity\Http\RequireActiveSession;
use App\Modules\Reporting\Http\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware([DevelopmentOnly::class, 'auth', RequireActiveSession::class])->group(function () {
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/exports/{export}', [ReportController::class, 'download'])->whereNumber('export')->middleware('throttle:20,1');
    Route::get('/reports/{type}', [ReportController::class, 'index'])->whereIn('type', ['knowledge', 'attitude', 'performance', 'combined', 'passport', 'comparison']);
    Route::post('/reports/{type}/export', [ReportController::class, 'export'])->whereIn('type', ['knowledge', 'attitude', 'performance', 'combined', 'passport', 'comparison'])->middleware('throttle:5,1');
});
