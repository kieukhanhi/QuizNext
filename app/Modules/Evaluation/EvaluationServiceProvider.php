<?php

namespace App\Modules\Evaluation;

use App\Modules\Evaluation\Contracts\AssessmentEligibility;
use App\Modules\Evaluation\Contracts\EvaluationContext;
use App\Modules\Evaluation\Contracts\QuizEligibility;
use App\Modules\Evaluation\Contracts\ScoringContext;
use App\Modules\Evaluation\Infrastructure\DatabaseAssessmentEligibility;
use App\Modules\Evaluation\Infrastructure\DatabaseEvaluationContext;
use App\Modules\Evaluation\Infrastructure\DatabaseQuizEligibility;
use App\Modules\Evaluation\Infrastructure\DatabaseScoringContext;
use Illuminate\Support\ServiceProvider;

final class EvaluationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AssessmentEligibility::class, DatabaseAssessmentEligibility::class);
        $this->app->bind(EvaluationContext::class, DatabaseEvaluationContext::class);
        $this->app->bind(QuizEligibility::class, DatabaseQuizEligibility::class);
        $this->app->bind(ScoringContext::class, DatabaseScoringContext::class);
    }
}
