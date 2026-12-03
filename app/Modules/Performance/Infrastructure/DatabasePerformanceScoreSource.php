<?php

namespace App\Modules\Performance\Infrastructure;

use App\Modules\Performance\Contracts\PerformanceScoreSource;
use Illuminate\Support\Facades\DB;

final class DatabasePerformanceScoreSource implements PerformanceScoreSource
{
    public function approvedScore(int $participant): ?array
    {
        $row = DB::table('performance_results')->where('participant_id', $participant)->where('state', 'approved')->orderByDesc('revision')->first(['revision', 'score']);

        return $row === null ? null : ['revision' => (int) $row->revision, 'score' => (string) $row->score];
    }
}
