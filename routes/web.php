<?php

use App\Shared\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Technical preview only. No public employee or admin business endpoints.
Route::get('/', function () {
    abort_unless(app()->environment('local', 'testing'), 404);

    return Inertia::render('Core/Welcome', [
        'phase' => '05-core',
        'status' => 'foundation',
    ]);
})->name('core.preview');

Route::get('/internal/v1/core/status', function (Request $request) {
    abort_unless(app()->environment('local', 'testing'), 404);

    return JsonResponse::success($request, [
        'phase' => '05-core',
        'status' => 'foundation',
    ]);
})->middleware('throttle:60,1')->name('core.status');
