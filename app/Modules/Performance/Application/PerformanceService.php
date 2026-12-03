<?php

namespace App\Modules\Performance\Application;

use App\Modules\Evaluation\Contracts\AssessmentEligibility;
use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class PerformanceService
{
    public function __construct(private AssessmentEligibility $eligibility, private AccessControl $access, private AuditWriter $audit) {}

    /** Validate an import candidate inside a transaction; does not mutate data. */
    public function validateRecord(int $actor, int $participant, array $input): ?stdClass
    {
        abort_unless($this->access->global($actor, 'performance.manage'), 403);
        $context = $this->eligibility->requireParticipant($participant, 'performance');
        abort_unless((int) DB::table('users')->where('id', $actor)->value('employee_id') !== (int) $context['employee_id'], 403);
        $old = DB::table('performance_results')->where('participant_id', $participant)->orderByDesc('revision')->lockForUpdate()->first();
        $revision = $old === null ? 0 : (int) $old->revision;
        if ($revision !== (int) $input['revision']) {
            throw ValidationException::withMessages(['revision' => 'Phiên bản điểm đã thay đổi. Tải lại hoặc cập nhật CSV.']);
        }

        return $old;
    }

    public function record(int $actor, int $participant, array $input, string $source = 'manual'): int
    {
        abort_unless($this->access->global($actor, 'performance.manage'), 403);

        return DB::transaction(function () use ($actor, $participant, $input, $source): int {
            $old = $this->validateRecord($actor, $participant, $input);
            $revision = $old === null ? 0 : (int) $old->revision;
            $now = now('UTC');
            if ($old !== null && $old->state === 'draft') {
                DB::table('performance_results')->where('id', $old->id)->update(['state' => 'superseded', 'updated_at' => $now]);
            }
            $id = (int) DB::table('performance_results')->insertGetId(['participant_id' => $participant, 'revision' => $revision + 1, 'score' => (string) $input['score'], 'state' => 'draft', 'source_kind' => $source, 'recorded_by' => $actor, 'recorded_at' => $now, 'reason' => $input['reason'], 'created_at' => $now, 'updated_at' => $now]);
            $this->audit->record($actor, 'performance.record', 'performance_result', (string) $id);

            return $id;
        });
    }

    public function approve(int $actor, int $result): void
    {
        abort_unless($this->access->global($actor, 'performance.manage'), 403);
        DB::transaction(function () use ($actor, $result): void {
            $row = DB::table('performance_results')->where('id', $result)->first();
            abort_if($row === null, 404);
            $context = $this->eligibility->requireParticipant((int) $row->participant_id, 'performance', true);
            $employee = DB::table('users')->where('id', $actor)->value('employee_id');
            abort_unless((int) $employee !== (int) $context['employee_id'], 403);
            $latest = DB::table('performance_results')->where('participant_id', $row->participant_id)->orderByDesc('revision')->lockForUpdate()->first();
            abort_unless($latest !== null && (int) $latest->id === $result && $latest->state === 'draft', 409);
            $now = now('UTC');
            DB::table('performance_results')->where('participant_id', $row->participant_id)->where('state', 'approved')->update(['state' => 'superseded', 'updated_at' => $now]);
            DB::table('performance_results')->where('id', $result)->update(['state' => 'approved', 'updated_at' => $now]);
            $this->audit->record($actor, 'performance.approve', 'performance_result', (string) $result);
        });
    }
}
