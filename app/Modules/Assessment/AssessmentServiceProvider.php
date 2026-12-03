<?php

namespace App\Modules\Assessment;

use App\Modules\Assessment\Contracts\AssessmentProgress;
use App\Modules\Assessment\Contracts\AttitudeScoreSource;
use App\Modules\Assessment\Infrastructure\DatabaseAssessmentProgress;
use App\Modules\Assessment\Infrastructure\DatabaseAttitudeScoreSource;
use Illuminate\Support\ServiceProvider;

final class AssessmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AssessmentProgress::class, DatabaseAssessmentProgress::class);
        $this->app->bind(AttitudeScoreSource::class, DatabaseAttitudeScoreSource::class);
    }
}
