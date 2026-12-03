<?php

namespace App\Modules\Quiz\Infrastructure;

use App\Modules\Quiz\Contracts\KnowledgeScoreSource;
use Illuminate\Support\Facades\DB;

final class DatabaseKnowledgeScoreSource implements KnowledgeScoreSource
{
    public function releasedScores(int $participant): array
    {
        $rows = DB::table('exam_attempts as a')->leftJoin('knowledge_results as r', 'r.attempt_id', '=', 'a.id')->where('a.participant_id', $participant)->where('a.origin', 'native')->orderBy('a.attempt_no')->get(['a.attempt_no', 'a.state', 'r.id', 'r.percentage', 'r.origin', 'r.quality']);
        $attempts = [];
        foreach ($rows as $row) {
            if ($row->state !== 'published' || $row->id === null || $row->percentage === null || $row->origin !== 'native' || $row->quality !== 'complete') {
                return ['ready' => false, 'attempts' => []];
            }
            $attempts[] = ['id' => (int) $row->id, 'attempt_no' => (int) $row->attempt_no, 'score' => number_format((float) $row->percentage, 6, '.', '')];
        }

        return ['ready' => $attempts !== [], 'attempts' => $attempts];
    }
}
