<?php

namespace App\Modules\Quiz;

use App\Modules\Quiz\Contracts\KnowledgeScoreSource;
use App\Modules\Quiz\Contracts\QuizProgress;
use App\Modules\Quiz\Infrastructure\DatabaseKnowledgeScoreSource;
use App\Modules\Quiz\Infrastructure\DatabaseQuizProgress;
use Illuminate\Support\ServiceProvider;

final class QuizServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(KnowledgeScoreSource::class, DatabaseKnowledgeScoreSource::class);
        $this->app->bind(QuizProgress::class, DatabaseQuizProgress::class);
    }
}
