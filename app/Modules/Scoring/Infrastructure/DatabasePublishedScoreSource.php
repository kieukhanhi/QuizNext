<?php

namespace App\Modules\Scoring\Infrastructure;

use App\Modules\Scoring\Contracts\PublishedScoreSource;
use Illuminate\Support\Facades\DB;

final class DatabasePublishedScoreSource implements PublishedScoreSource
{
    public function result(int $participant): ?array
    {
        $row = DB::table('published_result_pointers as p')->join('evaluation_results as r', 'r.id', '=', 'p.result_id')->where('p.participant_id', $participant)->where('r.state', 'published')->first(['r.id', 'r.revision', 'r.rule_version_id', 'r.final_score', 'r.rating_code', 'r.intermediate_values', 'r.published_at']);
        if ($row === null) {
            return null;
        }
        $values = json_decode((string) $row->intermediate_values, true, 512, JSON_THROW_ON_ERROR);

        return ['id' => (int) $row->id, 'revision' => (int) $row->revision, 'rule_version_id' => (int) $row->rule_version_id, 'final_score' => $row->final_score === null ? null : number_format((float) $row->final_score, 6, '.', ''), 'rating_code' => $row->rating_code, 'rating_label' => $values['rating_label'], 'work_score' => $values['work_score'], 'published_at' => $row->published_at];
    }
}
