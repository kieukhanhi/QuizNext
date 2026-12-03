<?php

namespace App\Modules\Assessment;

use App\Modules\Assessment\Contracts\AssessmentProgress;
use App\Modules\Assessment\Infrastructure\DatabaseAssessmentProgress;
use Illuminate\Support\ServiceProvider;

final class AssessmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AssessmentProgress::class, DatabaseAssessmentProgress::class);
    }
}
