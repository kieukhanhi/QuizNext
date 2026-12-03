<?php

namespace App\Modules\Evaluation\Infrastructure;

use App\Modules\Evaluation\Contracts\ScoringContext;
use Illuminate\Support\Facades\DB;

final class DatabaseScoringContext implements ScoringContext
{
    public function requireReview(int $participant): array
    {
        abort_unless(DB::connection()->transactionLevel() > 0, 409);
        $p = DB::table('evaluation_participants')->where('id', $participant)->first();
        abort_if($p === null, 404);
        $cycle = DB::table('evaluation_cycles')->where('id', $p->cycle_id)->lockForUpdate()->first();
        abort_unless($cycle !== null && $cycle->state === 'reviewing' && $cycle->locked_at === null && $p->eligibility_state === 'eligible' && now('UTC')->format('Y-m-d H:i:s.u') >= $cycle->ends_at, 409, 'Scoring requires the unlocked review stage.');
        $version = DB::table('cycle_versions')->where('id', $p->cycle_version_id)->where('cycle_id', $p->cycle_id)->where('state', 'published')->first();
        abort_if($version === null, 409);
        $config = json_decode((string) $version->config, true, 512, JSON_THROW_ON_ERROR);
        $snapshot = json_decode((string) $p->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);

        return ['cycle_id' => (int) $cycle->id, 'employee_id' => (int) $p->employee_id, 'cycle_version_id' => (int) $version->id, 'components' => array_keys($config['components']), 'exemptions' => array_keys($snapshot['component_exemptions'] ?? [])];
    }
}
