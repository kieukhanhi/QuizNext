<?php

namespace App\Modules\Scoring\Infrastructure;

use App\Modules\Scoring\Contracts\ScoringProgress;
use Illuminate\Support\Facades\DB;

final class DatabaseScoringProgress implements ScoringProgress
{
    public function readyToLock(int $cycle): bool
    {
        $missing = DB::table('evaluation_participants as p')->leftJoin('published_result_pointers as x', 'x.participant_id', '=', 'p.id')->leftJoin('evaluation_results as r', 'r.id', '=', 'x.result_id')
            ->where('p.cycle_id', $cycle)->where('p.eligibility_state', 'eligible')
            ->where(fn ($q) => $q->whereNull('r.id')->orWhere('r.state', '<>', 'published')->orWhere('r.origin', '<>', 'native'))->exists();
        $pending = DB::table('evaluation_results as r')->join('evaluation_participants as p', 'p.id', '=', 'r.participant_id')->where('p.cycle_id', $cycle)->whereIn('r.state', ['incomplete', 'draft', 'approved'])->exists();

        return ! $missing && ! $pending;
    }
}
