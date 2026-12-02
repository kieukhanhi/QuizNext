<?php

use App\Shared\Http\JsonErrors;
use App\Shared\Http\Middleware\BaselineHeaders;
use App\Shared\Http\Middleware\HandleInertiaRequests;
use App\Shared\Http\Middleware\RequestCorrelation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestCorrelation::class);
        $middleware->trimStrings(except: ['current_password', 'password', 'password_confirmation']);
        $middleware->append(BaselineHeaders::class);
        $middleware->web(append: [HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'token']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('internal/v1/*') || $request->expectsJson());
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('internal/v1/*') ? JsonErrors::render($e, $request) : null);
    })->create();
