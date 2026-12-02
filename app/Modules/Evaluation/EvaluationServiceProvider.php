<?php

namespace App\Modules\Evaluation;

use App\Modules\Evaluation\Contracts\EvaluationContext;
use App\Modules\Evaluation\Infrastructure\DatabaseEvaluationContext;
use Illuminate\Support\ServiceProvider;

final class EvaluationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EvaluationContext::class, DatabaseEvaluationContext::class);
    }
}
