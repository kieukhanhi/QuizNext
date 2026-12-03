<?php

namespace App\Modules\Quiz\Contracts;

interface QuizProgress
{
    public function hasOpenAttempts(int $cycle): bool;
}
