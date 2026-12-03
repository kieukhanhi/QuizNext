<?php

namespace App\Modules\Scoring\Application;

use App\Modules\Assessment\Contracts\AssessmentProgress;
use App\Modules\Evaluation\Contracts\ScoringContext;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Performance\Contracts\PerformanceProgress;
use App\Modules\Quiz\Contracts\QuizProgress;
use App\Modules\Scoring\Domain\ScoreCalculator;
use App\Modules\Workflow\Contracts\ResultWorkflow;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class ResultService
{
    public function __construct(private AccessControl $access, private ScoringContext $context, private RuleService $rules, private ScoreInputs $inputs, private ScoreCalculator $calculator, private ResultWorkflow $workflow, private AuditWriter $audit) {}

    private function notSelf(int $actor, int $employee): void
    {
        abort_unless((int) DB::table('users')->where('id', $actor)->value('employee_id') !== $employee, 403);
    }

    private function pinned(int $cycle): ?stdClass
    {
        return DB::table('evaluation_results as r')->join('evaluation_participants as p', 'p.id', '=', 'r.participant_id')
            ->where('p.cycle_id', $cycle)->where('r.origin', 'native')->orderBy('r.id')->first(['r.rule_version_id', 'r.input_snapshot']);
    }

    private function plan(int $participant, array $context, int $ruleId, int $workflowId, ?int $knowledge): array
    {
        $pin = $this->pinned($context['cycle_id']);
        if ($pin !== null) {
            $first = json_decode((string) $pin->input_snapshot, true, 512, JSON_THROW_ON_ERROR);
            if ((int) $pin->rule_version_id !== $ruleId || (int) $first['workflow_version_id'] !== $workflowId) {
                throw ValidationException::withMessages(['rule_version_id' => 'Kỳ đã ghim phiên bản quy tắc và luồng duyệt; không trộn phiên bản.']);
            }
        }
        $row = $this->rules->version($ruleId, $pin !== null);
        $this->workflow->requireVersion($workflowId, $pin !== null);
        $rule = json_decode((string) $row->config, true, 512, JSON_THROW_ON_ERROR)['definition'];
        $source = $this->inputs->collect($participant, $context, $rule, $knowledge);

        return ['source' => $source, 'calculation' => $this->calculator->calculate($rule, $source)];
    }

    public function preview(int $actor, int $participant, array $input): array
    {
        abort_unless($this->access->global($actor, 'scoring.manage'), 403);

        return DB::transaction(function () use ($actor, $participant, $input): array {
            $context = $this->context->requireReview($participant);
            $this->notSelf($actor, $context['employee_id']);

            return $this->plan($participant, $context, (int) $input['rule_version_id'], (int) $input['workflow_version_id'], isset($input['knowledge_result_id']) ? (int) $input['knowledge_result_id'] : null);
        });
    }

    public function calculate(int $actor, int $participant, array $input): int
    {
        abort_unless($this->access->global($actor, 'scoring.manage'), 403);

        return DB::transaction(function () use ($actor, $participant, $input): int {
            $context = $this->context->requireReview($participant);
            $this->notSelf($actor, $context['employee_id']);
            $old = DB::table('evaluation_results')->where('participant_id', $participant)->orderByDesc('revision')->lockForUpdate()->first();
            $revision = $old === null ? 0 : (int) $old->revision;
            if ($revision !== (int) $input['revision']) {
                throw ValidationException::withMessages(['revision' => 'Kết quả đã thay đổi, hãy tải lại.']);
            }
            abort_unless($old === null || in_array($old->state, ['incomplete', 'superseded', 'published'], true), 409, 'Resolve the current approval before recalculation.');
            $plan = $this->plan($participant, $context, (int) $input['rule_version_id'], (int) $input['workflow_version_id'], isset($input['knowledge_result_id']) ? (int) $input['knowledge_result_id'] : null);
            $source = $plan['source'];
            $calculation = $plan['calculation'];
            $snapshot = ['creator_id' => $actor, 'workflow_version_id' => (int) $input['workflow_version_id'], 'context' => $context, 'source' => $source, 'reason' => $input['reason']];
            $now = now('UTC');
            if ($old !== null && $old->state === 'incomplete') {
                DB::table('evaluation_results')->where('id', $old->id)->update(['state' => 'superseded', 'updated_at' => $now]);
            }
            $id = (int) DB::table('evaluation_results')->insertGetId(['participant_id' => $participant, 'revision' => $revision + 1, 'rule_version_id' => $input['rule_version_id'], 'knowledge_result_id' => $source['knowledge']['id'] ?? null, 'assessment_id' => $source['attitude']['id'] ?? null, 'performance_result_id' => $source['performance']['id'] ?? null, 'input_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'intermediate_values' => json_encode($calculation, JSON_THROW_ON_ERROR), 'final_score' => $calculation['final_score'], 'rating_code' => $calculation['rating_code'], 'state' => $calculation['state'], 'origin' => 'native', 'lock_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            if ($calculation['state'] === 'draft') {
                $this->workflow->start((int) $input['workflow_version_id'], $id, $revision + 1, $context['cycle_id']);
            }
            $this->audit->record($actor, 'scoring.calculate', 'evaluation_result', (string) $id);

            return $id;
        });
    }

    /** Acquire cycle before result row, as all writers in upstream engines do. */
    private function locked(int $id): array
    {
        $result = DB::table('evaluation_results')->where('id', $id)->where('origin', 'native')->first();
        abort_if($result === null, 404);
        $context = $this->context->requireReview((int) $result->participant_id);
        $row = DB::table('evaluation_results')->where('id', $id)->lockForUpdate()->first();
        abort_if($row === null, 404);

        return [$row, $context, json_decode((string) $row->input_snapshot, true, 512, JSON_THROW_ON_ERROR)];
    }

    private function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonical($item);
            }
        }

        return $value;
    }

    private function assertFresh(stdClass $row, array $context, array $snapshot): void
    {
        $plan = $this->plan((int) $row->participant_id, $context, (int) $row->rule_version_id, (int) $snapshot['workflow_version_id'], isset($snapshot['source']['knowledge']['id']) ? (int) $snapshot['source']['knowledge']['id'] : null);
        if ($this->canonical($snapshot['context']) !== $this->canonical($context) || $this->canonical($snapshot['source']) !== $this->canonical($plan['source']) || $this->canonical(json_decode((string) $row->intermediate_values, true, 512, JSON_THROW_ON_ERROR)) !== $this->canonical($plan['calculation'])) {
            throw ValidationException::withMessages(['result' => 'Dữ liệu nguồn đã thay đổi. Từ chối/hủy và tính lại phiên bản mới.']);
        }
    }

    public function decide(int $actor, int $result, array $input): void
    {
        DB::transaction(function () use ($actor, $result, $input): void {
            [$row, $context, $snapshot] = $this->locked($result);
            abort_unless($row->state === 'draft', 409);
            $this->notSelf($actor, $context['employee_id']);
            $state = $this->workflow->decide($actor, $result, $context['employee_id'], (int) $snapshot['creator_id'], (int) $input['lock_version'], $input['decision'], $input['reason'] ?? null);
            if ($input['decision'] === 'approve') {
                $this->assertFresh($row, $context, $snapshot);
            }
            DB::table('evaluation_results')->where('id', $result)->update(['state' => $state === 'approved' ? 'approved' : ($state === 'rejected' ? 'superseded' : 'draft'), 'lock_version' => (int) $row->lock_version + 1, 'updated_at' => now('UTC')]);
        });
    }

    public function cancel(int $actor, int $result, string $reason): void
    {
        abort_unless($this->access->global($actor, 'scoring.publish'), 403);
        DB::transaction(function () use ($actor, $result, $reason): void {
            [$row, $context, $snapshot] = $this->locked($result);
            $this->notSelf($actor, $context['employee_id']);
            abort_unless(in_array($row->state, ['incomplete', 'draft', 'approved'], true), 409);
            if ($row->state === 'incomplete') {
                $this->workflow->start((int) $snapshot['workflow_version_id'], $result, (int) $row->revision, $context['cycle_id']);
            }
            $this->workflow->cancel($actor, $result, $reason);
            DB::table('evaluation_results')->where('id', $result)->update(['state' => 'superseded', 'lock_version' => (int) $row->lock_version + 1, 'updated_at' => now('UTC')]);
            $this->audit->record($actor, 'scoring.cancel', 'evaluation_result', (string) $result);
        });
    }

    public function publish(int $actor, int $result, int $lockVersion): void
    {
        abort_unless($this->access->global($actor, 'scoring.publish'), 403);
        DB::transaction(function () use ($actor, $result, $lockVersion): void {
            [$row, $context, $snapshot] = $this->locked($result);
            $this->notSelf($actor, $context['employee_id']);
            abort_unless($row->state === 'approved' && $this->workflow->status($result)['state'] === 'approved', 409);
            if ((int) $row->lock_version !== $lockVersion) {
                throw ValidationException::withMessages(['lock_version' => 'Kết quả đã thay đổi.']);
            }
            $cycle = $context['cycle_id'];
            if (app(QuizProgress::class)->hasOpenAttempts($cycle) || app(AssessmentProgress::class)->hasPending($cycle) || app(PerformanceProgress::class)->hasPending($cycle)) {
                throw ValidationException::withMessages(['result' => 'Còn dữ liệu nghiệp vụ chưa chốt trong kỳ.']);
            }
            $this->assertFresh($row, $context, $snapshot);
            $now = now('UTC');
            $prior = DB::table('published_result_pointers')->where('participant_id', $row->participant_id)->lockForUpdate()->first();
            if ($prior !== null) {
                DB::table('evaluation_results')->where('id', $prior->result_id)->update(['state' => 'superseded', 'updated_at' => $now]);
                DB::table('published_result_pointers')->where('id', $prior->id)->update(['result_id' => $result, 'published_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table('published_result_pointers')->insert(['participant_id' => $row->participant_id, 'result_id' => $result, 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('evaluation_results')->where('id', $result)->update(['state' => 'published', 'published_at' => $now, 'lock_version' => $lockVersion + 1, 'updated_at' => $now]);
            $this->audit->record($actor, 'scoring.publish', 'evaluation_result', (string) $result);
        });
    }
}
