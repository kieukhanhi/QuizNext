<?php

namespace App\Modules\Scoring;

use App\Modules\Scoring\Contracts\PublishedScoreSource;
use App\Modules\Scoring\Contracts\ScoringProgress;
use App\Modules\Scoring\Infrastructure\DatabasePublishedScoreSource;
use App\Modules\Scoring\Infrastructure\DatabaseScoringProgress;
use Illuminate\Support\ServiceProvider;

final class ScoringServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ScoringProgress::class, DatabaseScoringProgress::class);
        $this->app->bind(PublishedScoreSource::class, DatabasePublishedScoreSource::class);
    }
}
