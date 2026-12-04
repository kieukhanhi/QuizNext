<?php

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Identity\Http\AccountController;
use App\Modules\Identity\Http\AuditController;
use App\Modules\Identity\Http\DevelopmentOnly;
use App\Modules\Identity\Http\RecoveryController;
use App\Modules\Identity\Http\RequireActiveSession;
use App\Modules\Identity\Http\SessionController;
use App\Modules\Organization\Http\CatalogController;
use App\Modules\Organization\Http\EmployeeController;
use App\Modules\Organization\Http\ImportController;
use App\Modules\Organization\Http\ManagerLinkController;
use App\Modules\Organization\Http\ProfileController;
use App\Modules\Reporting\Application\ReportScope;
use App\Shared\Http\CsvBatchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(DevelopmentOnly::class)->group(function () {
    Route::get('/login', [SessionController::class, 'login'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:40,1');
    Route::get('/forgot-password', [RecoveryController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [RecoveryController::class, 'send'])->middleware('throttle:10,15');
    Route::get('/reset-password/{token}', [RecoveryController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [RecoveryController::class, 'reset'])->middleware('throttle:10,15');
    Route::middleware(['auth', RequireActiveSession::class])->group(function () {
        Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
        Route::get('/workspace', function (Request $request, AccessControl $access) {
            $id = (int) $request->user()->getAuthIdentifier();

            return Inertia::render('Identity/Workspace', [
                'login' => $request->user()->login,
                'canReporting' => app(ReportScope::class)->types($id) !== [],
                'canRead' => $access->employeeIds($id, 'organization.read') !== [],
                'canManage' => $access->global($id, 'organization.manage'),
                'canIdentity' => $access->global($id, 'identity.manage'),
                'canProfile' => $request->user()->employee_id !== null && $access->employeeIds($id, 'profile.read') !== [],
            ]);
        })->name('workspace');
        Route::get('/admin/import-center', [CsvBatchController::class, 'index']);
        Route::post('/admin/csv/{kind}/preview', [CsvBatchController::class, 'preview'])->middleware('throttle:csv-preview');
        Route::post('/admin/csv/{kind}', [CsvBatchController::class, 'store'])->middleware('throttle:csv-import');
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::get('/admin/employees', [EmployeeController::class, 'index']);
        Route::post('/admin/employees', [EmployeeController::class, 'store']);
        Route::patch('/admin/employees/{employee}', [EmployeeController::class, 'update'])->whereNumber('employee');
        Route::get('/admin/employees/export', [EmployeeController::class, 'export']);
        Route::post('/admin/employees/import', [ImportController::class, 'store'])->middleware('throttle:5,1');
        Route::get('/admin/catalogs', [CatalogController::class, 'index']);
        Route::post('/admin/catalogs/{kind}/{id?}', [CatalogController::class, 'save'])->whereNumber('id');
        Route::get('/admin/manager-links', [ManagerLinkController::class, 'index']);
        Route::post('/admin/manager-links', [ManagerLinkController::class, 'store']);
        Route::get('/admin/audit', [AuditController::class, 'index']);
        Route::get('/admin/accounts', [AccountController::class, 'index']);
        Route::post('/admin/accounts', [AccountController::class, 'store'])->middleware('throttle:10,1');
        Route::post('/admin/grants', [AccountController::class, 'grant'])->middleware('throttle:10,1');
        Route::delete('/admin/grants/{grant}', [AccountController::class, 'revoke'])->whereNumber('grant')->middleware('throttle:10,1');
        Route::post('/admin/accounts/{user}/disable', [AccountController::class, 'disable'])->whereNumber('user')->middleware('throttle:10,1');
        Route::post('/admin/accounts/{user}/enable', [AccountController::class, 'enable'])->whereNumber('user')->middleware('throttle:10,1');
    });
});
