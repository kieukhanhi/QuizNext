<?php

use App\Modules\Identity\Http\DevelopmentOnly;
use App\Shared\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Technical preview only. No public employee or admin business endpoints.
Route::get('/', function () {
    if (app()->environment('production')) {
        return redirect()->route('login');
    }

    return Inertia::render('Core/Welcome', [
        'phase' => '05-core',
        'status' => 'foundation',
    ]);
})->middleware(DevelopmentOnly::class)->name('core.preview');

Route::get('/internal/v1/core/status', function (Request $request) {
    abort_unless(app()->environment('local', 'testing'), 404);

    return JsonResponse::success($request, [
        'phase' => '05-core',
        'status' => 'foundation',
    ]);
})->middleware('throttle:60,1')->name('core.status');

Route::prefix('preview')->group(function () {
    Route::get('/', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Preview/Index');
    });
    Route::get('/login', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Auth/LoginPreview');
    });
    Route::get('/admin', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Admin/DashboardPreview');
    });
    Route::get('/admin/employees', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Admin/EmployeesPreview');
    });
    Route::get('/employee', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Employee/HomePreview');
    });
    Route::get('/employee/quiz', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Employee/QuizPreview');
    });
    Route::get('/components', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Preview/Components');
    });
    Route::get('/{portal}/{module}', function (string $portal, string $module) {
        abort_unless(app()->environment('local', 'testing'), 404);
        $modules = [
            'admin' => [
                'evaluation' => ['Kỳ đánh giá', 8],
                'question-bank' => ['Ngân hàng câu hỏi', 9],
                'exams' => ['Tổ chức thi', 9],
                'assessment' => ['Đánh giá thái độ', 10],
                'performance' => ['Hiệu suất kinh doanh', 10],
                'passport' => ['H&S Passport', 12],
                'reporting' => ['Báo cáo & Phân tích', 13],
                'support' => ['Truyền thông & Trợ giúp', 12],
                'settings' => ['Quản trị hệ thống', 7],
            ],
            'employee' => [
                'evaluation' => ['Kỳ đánh giá', 8],
                'results' => ['Kết quả', 13],
                'passport' => ['H&S Passport', 12],
                'support' => ['Thông báo & Trợ giúp', 12],
                'profile' => ['Hồ sơ', 7],
            ],
        ];
        abort_unless(isset($modules[$portal][$module]), 404);

        return Inertia::render('Preview/ModulePlaceholder', [
            'portal' => $portal,
            'title' => $modules[$portal][$module][0],
            'phase' => $modules[$portal][$module][1],
        ]);
    })->whereIn('portal', ['admin', 'employee']);
});

require __DIR__.'/identity.php';

require __DIR__.'/evaluation.php';

require __DIR__.'/quiz.php';

require __DIR__.'/assessment.php';

require __DIR__.'/scoring.php';

require __DIR__.'/passport.php';

require __DIR__.'/reporting.php';
