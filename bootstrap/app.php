<?php

use App\Modules\Identity\Http\DevelopmentOnly;
use App\Shared\Http\JsonErrors;
use App\Shared\Http\Middleware\BaselineHeaders;
use App\Shared\Http\Middleware\HandleInertiaRequests;
use App\Shared\Http\Middleware\RequestCorrelation;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestCorrelation::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, DevelopmentOnly::class);
        $middleware->trimStrings(except: ['current_password', 'password', 'password_confirmation']);
        $middleware->append(BaselineHeaders::class);
        $middleware->web(append: [HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'token']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('internal/v1/*') || $request->expectsJson());
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }
            $destination = match (true) {
                $request->is('reports', 'reports/*') => '/reports'.($request->route('type') !== null ? '/'.$request->route('type') : ''),
                $request->is('passport/catalog', 'passport/catalog/*') => '/passport/catalog',
                $request->is('passport', 'passport/*') => '/passport'.($request->route('submission') !== null ? '/submissions/'.(int) $request->route('submission') : ''),
                $request->is('notifications/manage', 'notifications/manage/*') => '/notifications/manage',
                $request->is('notifications', 'notifications/*') => '/notifications',
                $request->is('support', 'support/*') => '/support',
                $request->is('scoring/rules', 'scoring/rules/*') => '/scoring/rules',
                $request->is('scoring/workflows', 'scoring/workflows/*') => '/scoring/workflows',
                $request->is('scoring', 'scoring/*') => '/scoring/results'.($request->route('result') !== null ? '/'.(int) $request->route('result') : ''),
                $request->is('assessment/templates', 'assessment/templates/*') => '/assessment/templates',
                $request->is('assessment', 'assessment/*') => '/assessment'.($request->route('assessment') !== null ? '/'.(int) $request->route('assessment') : ''),
                $request->is('performance', 'performance/*') => '/performance',
                $request->is('question-bank/categories', 'question-bank/categories/*') => '/question-bank/categories',
                $request->is('question-bank', 'question-bank/*') => '/question-bank'.($request->route('question') !== null ? '/'.(int) $request->route('question') : ''),
                $request->is('quiz/exams', 'quiz/exams/*') => '/quiz/exams',
                $request->is('quiz', 'quiz/*') => '/quiz',
                $request->is('evaluations', 'evaluations/*') => '/evaluations'.($request->route('cycle') !== null ? '/'.(int) $request->route('cycle') : ''),
                $request->is('admin/employees', 'admin/employees/*') => '/admin/employees',
                $request->is('admin/manager-links') => '/admin/manager-links',
                $request->is('admin/catalogs', 'admin/catalogs/*') => '/admin/catalogs',
                $request->is('admin/accounts', 'admin/accounts/*', 'admin/grants', 'admin/grants/*') => '/admin/accounts',
                $request->is('login') => '/login',
                $request->is('forgot-password', 'reset-password') => '/forgot-password',
                default => null,
            };
            if ($request->is('reset-password')) {
                $token = $request->input('token');
                $email = $request->input('email');
                if (is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) && is_string($email) && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $destination = route('password.reset', ['token' => $token, 'email' => $email], false);
                }
            }

            return $destination === null ? null : redirect($destination)->withErrors($e->errors(), $e->errorBag);
        });
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('internal/v1/*') ? JsonErrors::render($e, $request) : null);
    })->create();
