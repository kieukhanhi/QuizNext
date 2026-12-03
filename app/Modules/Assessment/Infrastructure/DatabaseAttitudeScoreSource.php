<?php

namespace App\Modules\Assessment\Infrastructure;

use App\Modules\Assessment\Contracts\AttitudeScoreSource;
use Illuminate\Support\Facades\DB;

final class DatabaseAttitudeScoreSource implements AttitudeScoreSource
{
    public function approvedScore(int $participant): ?array
    {
        $row = DB::table('assessments')->where('participant_id', $participant)->where('state', 'approved')->where('origin', 'native')->orderByDesc('revision')->first(['revision', 'score', 'template_version_id']);
        if ($row === null || $row->score === null || $row->template_version_id === null) {
            return null;
        }

        return ['revision' => (int) $row->revision, 'score' => (string) $row->score, 'maximum' => (int) DB::table('assessment_criteria')->where('template_version_id', $row->template_version_id)->sum('max_points'), 'template_version_id' => (int) $row->template_version_id];
    }
}
