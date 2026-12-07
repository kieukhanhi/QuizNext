<?php

namespace App\Providers;

use App\Shared\Contracts\Clock;
use App\Shared\Infrastructure\SystemClock;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Vibe Host terminates HTTPS at its reverse proxy; PHP can receive HTTP upstream.
        // Only force HTTPS for production origins explicitly configured with https://.
        if ($this->app->environment('production') && parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https') {
            URL::forceScheme('https');
        }

        RateLimiter::for('csv-preview', fn (Request $request) => Limit::perMinute(30)
            ->by('preview:'.$request->user()?->getAuthIdentifier())
            ->response(fn (Request $request, array $headers) => $this->csvThrottled($request, $headers)));

        RateLimiter::for('csv-import', function (Request $request) {
            $accounts = $request->route('kind') === 'accounts';

            return Limit::perMinute($accounts ? 5 : 20)
                ->by(($accounts ? 'accounts:' : 'import:').$request->user()?->getAuthIdentifier())
                ->response(fn (Request $request, array $headers) => $this->csvThrottled($request, $headers));
        });
    }

    private function csvThrottled(Request $request, array $headers): JsonResponse|RedirectResponse
    {
        $seconds = max(1, (int) ($headers['Retry-After'] ?? 60));
        $message = 'Đã đạt giới hạn số lần nhập hoặc kiểm tra CSV. Vui lòng thử lại sau '.$seconds.' giây. Yêu cầu này chưa được xử lý.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['file' => [$message]]], 429, $headers);
        }

        return back()->withErrors(['file' => $message])->withHeaders($headers);
    }

    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
    }
}
