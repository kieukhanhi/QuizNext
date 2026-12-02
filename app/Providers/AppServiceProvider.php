<?php

namespace App\Providers;

use App\Shared\Contracts\Clock;
use App\Shared\Infrastructure\SystemClock;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
    }
}
