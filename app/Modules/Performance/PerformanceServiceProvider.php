<?php

namespace App\Modules\Performance;

use App\Modules\Performance\Contracts\PerformanceScoreSource;
use App\Modules\Performance\Infrastructure\DatabasePerformanceScoreSource;
use Illuminate\Support\ServiceProvider;

final class PerformanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PerformanceScoreSource::class, DatabasePerformanceScoreSource::class);
    }
}
