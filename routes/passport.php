<?php

use App\Modules\Identity\Http\DevelopmentOnly;
use App\Modules\Identity\Http\RequireActiveSession;
use App\Modules\Notification\Http\NotificationController;
use App\Modules\Passport\Http\EvidenceController;
use App\Modules\Passport\Http\PassportController;
use App\Modules\Support\Http\SupportController;
use Illuminate\Support\Facades\Route;

Route::middleware([DevelopmentOnly::class, 'auth', RequireActiveSession::class])->group(function () {
    Route::get('/passport/catalog', [PassportController::class, 'catalog']);
    Route::post('/passport/catalog/tasks', [PassportController::class, 'task']);
    Route::patch('/passport/catalog/tasks/{task}', [PassportController::class, 'task'])->whereNumber('task');
    Route::post('/passport/catalog/periods', [PassportController::class, 'period']);
    Route::post('/passport/catalog/periods/{period}/transition', [PassportController::class, 'transition'])->whereNumber('period');
    Route::get('/passport', [PassportController::class, 'index']);
    Route::post('/passport/tasks/{task}/save', [PassportController::class, 'save'])->whereNumber('task');
    Route::get('/passport/submissions/{submission}', [PassportController::class, 'show'])->whereNumber('submission');
    Route::post('/passport/submissions/{submission}/submit', [PassportController::class, 'submit'])->whereNumber('submission');
    Route::post('/passport/submissions/{submission}/decision', [PassportController::class, 'decide'])->whereNumber('submission');
    Route::post('/passport/submissions/{submission}/feedback', [PassportController::class, 'feedback'])->whereNumber('submission')->middleware('throttle:20,1');
    Route::post('/passport/submissions/{submission}/evidence', [EvidenceController::class, 'upload'])->whereNumber('submission')->middleware('throttle:10,1');
    Route::get('/passport/submissions/{submission}/evidence/{file}', [EvidenceController::class, 'download'])->whereNumber(['submission', 'file']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification');
    Route::get('/notifications/manage', [NotificationController::class, 'manage']);
    Route::post('/notifications/manage/templates', [NotificationController::class, 'template']);
    Route::post('/notifications/manage/announcement', [NotificationController::class, 'announcement'])->middleware('throttle:5,1');
    Route::get('/support', [SupportController::class, 'index']);
    Route::post('/support/articles', [SupportController::class, 'article']);
    Route::post('/support/articles/{article}/transition', [SupportController::class, 'transition'])->whereNumber('article');
    Route::post('/support/feedback', [SupportController::class, 'feedback'])->middleware('throttle:5,1');
    Route::post('/support/feedback/{feedback}/resolve', [SupportController::class, 'resolve'])->whereNumber('feedback');
});
