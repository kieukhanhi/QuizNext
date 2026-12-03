<?php

namespace App\Modules\Evaluation\Infrastructure;

use App\Modules\Evaluation\Contracts\AssessmentEligibility;
use App\Modules\Evaluation\Contracts\EvaluationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DatabaseAssessmentEligibility implements AssessmentEligibility
{
    public function __construct(private EvaluationContext $context) {}

    public function requireParticipant(int $participant, string $component, bool $approval = false): array
    {
        abort_unless(DB::connection()->transactionLevel() > 0, 409);
        $p = DB::table('evaluation_participants')->where('id', $participant)->first();
        abort_if($p === null, 404);
        $cycle = DB::table('evaluation_cycles')->where('id', $p->cycle_id)->lockForUpdate()->first();
        abort_unless($cycle !== null && $cycle->locked_at === null, 409);
        if (! $approval) {
            return $this->context->requireOpenComponent($participant, (int) $p->cycle_id, $component);
        }
        abort_unless(in_array($cycle->state, ['active', 'reviewing'], true) && $p->eligibility_state === 'eligible', 409);
        $version = DB::table('cycle_versions')->where('id', $p->cycle_version_id)->where('cycle_id', $p->cycle_id)->where('state', 'published')->first();
        abort_if($version === null, 409);
        $config = json_decode((string) $version->config, true, 512, JSON_THROW_ON_ERROR);
        $snapshot = json_decode((string) $p->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
        $window = $config['components'][$component] ?? null;
        abort_unless(is_array($window) && ! isset($snapshot['component_exemptions'][$component]) && now('UTC')->format('Y-m-d H:i:s.u') >= $window['starts_at'], 409);

        return ['cycle_id' => (int) $p->cycle_id, 'participant_id' => $participant, 'employee_id' => (int) $p->employee_id, 'window' => $window];
    }

    public function candidates(string $component, ?array $employeeIds, ?int $cycle): array
    {
        $q = DB::table('evaluation_participants as p')->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id')->join('cycle_versions as v', 'v.id', '=', 'p.cycle_version_id')
            ->whereIn('c.state', ['active', 'reviewing'])->whereNull('c.locked_at')->where('p.eligibility_state', 'eligible')->where('v.state', 'published');
        if ($employeeIds !== null) {
            $q->whereIn('p.employee_id', $employeeIds);
        }
        if ($cycle !== null) {
            $q->where('p.cycle_id', $cycle);
        }

        return $q->orderByDesc('p.cycle_id')->orderBy('p.id')->limit(500)->get(['p.id', 'p.cycle_id', 'p.employee_id', 'p.scope_snapshot', 'v.config', 'c.name as cycle_name'])
            ->filter(function ($row) use ($component): bool {
                $config = json_decode((string) $row->config, true, 512, JSON_THROW_ON_ERROR);
                $snapshot = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);

                return isset($config['components'][$component]) && ! isset($snapshot['component_exemptions'][$component]);
            })->map(function ($row): array {
                $s = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);

                return ['id' => (int) $row->id, 'cycle_id' => (int) $row->cycle_id, 'employee_id' => (int) $row->employee_id, 'cycle_name' => $row->cycle_name, 'code' => $s['code'], 'full_name' => $s['full_name']];
            })->values()->all();
    }

    public function resolveParticipant(int $cycle, string $employeeCode): int
    {
        // Resolve by frozen participant snapshot, not current employee code.
        $matches = DB::table('evaluation_participants')->where('cycle_id', $cycle)->where('scope_snapshot->code', $employeeCode)->pluck('id');
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['csv' => 'Mã nhân viên không xác định duy nhất trong kỳ.']);
        }

        return (int) $matches->first();
    }
}
