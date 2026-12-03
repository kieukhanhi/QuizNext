<?php

namespace App\Modules\QuestionBank;

use App\Modules\QuestionBank\Contracts\QuestionPool;
use App\Modules\QuestionBank\Infrastructure\DatabaseQuestionPool;
use Illuminate\Support\ServiceProvider;

final class QuestionBankServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(QuestionPool::class, DatabaseQuestionPool::class);
    }
}
