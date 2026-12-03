<?php

namespace App\Modules\Assessment\Infrastructure;

use App\Modules\Assessment\Contracts\AssessmentProgress;
use Illuminate\Support\Facades\DB;

final class DatabaseAssessmentProgress implements AssessmentProgress
{
    public function hasPending(int $cycle): bool
    {
        return DB::table('assessments as a')->join('evaluation_participants as p', 'p.id', '=', 'a.participant_id')->where('p.cycle_id', $cycle)->whereIn('a.state', ['draft', 'submitted'])->exists();
    }
}
