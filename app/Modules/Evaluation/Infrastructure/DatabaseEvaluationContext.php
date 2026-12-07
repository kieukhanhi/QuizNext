<?php

namespace App\Modules\Evaluation\Infrastructure;

use App\Modules\Evaluation\Contracts\EvaluationContext;
use Illuminate\Support\Facades\DB;

final class DatabaseEvaluationContext implements EvaluationContext
{
    public function requireOpenComponent(int $participantId, int $cycleId, string $component): array
    {
        // Consumer must authorize actor and keep this check inside its write transaction.
        abort_unless(DB::connection()->transactionLevel() > 0, 409, 'Transaction required.');
        $cycle = DB::table('evaluation_cycles')->where('id', $cycleId)->lockForUpdate()->first();
        abort_unless($cycle !== null && $cycle->state === 'active' && $cycle->locked_at === null, 409);
        $participant = DB::table('evaluation_participants')->where('id', $participantId)->where('cycle_id', $cycleId)->first();
        abort_unless($participant !== null && $participant->eligibility_state === 'eligible', 409);
        $version = DB::table('cycle_versions')->where('id', $participant->cycle_version_id)->where('cycle_id', $cycleId)->where('state', 'published')->first();
        abort_unless($version !== null, 409);
        $config = json_decode((string) $version->config, true, 512, JSON_THROW_ON_ERROR);
        $snapshot = json_decode((string) $participant->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
        $window = $config['components'][$component] ?? null;
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        abort_unless(is_array($window) && ! isset($snapshot['component_exemptions'][$component]) && $now >= $cycle->starts_at && $now < $cycle->ends_at && $now >= $window['starts_at'] && $now < $window['ends_at'], 409);

        return ['cycle_id' => $cycleId, 'participant_id' => $participantId, 'employee_id' => (int) $participant->employee_id, 'cycle_version_id' => (int) $version->id, 'window' => $window];
    }
}
