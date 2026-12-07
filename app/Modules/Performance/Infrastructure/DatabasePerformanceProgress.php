<?php

namespace App\Modules\Performance\Infrastructure;

use App\Modules\Performance\Contracts\PerformanceProgress;
use Illuminate\Support\Facades\DB;

final class DatabasePerformanceProgress implements PerformanceProgress
{
    public function hasPending(int $cycle): bool
    {
        return DB::table('performance_results as r')->join('evaluation_participants as p', 'p.id', '=', 'r.participant_id')->where('p.cycle_id', $cycle)->whereIn('r.state', ['draft'])->exists();
    }
}
