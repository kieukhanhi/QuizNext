<?php

namespace App\Modules\Quiz\Infrastructure;

use App\Modules\Quiz\Contracts\QuizProgress;
use Illuminate\Support\Facades\DB;

final class DatabaseQuizProgress implements QuizProgress
{
    public function hasOpenAttempts(int $cycle): bool
    {
        return DB::table('exam_attempts')->where('cycle_id', $cycle)->where('state', 'in_progress')->exists();
    }
}
