<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Workflow\Contracts\ResultWorkflow;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class WorkflowService implements ResultWorkflow
{
    public function __construct(private AccessControl $access, private AuditWriter $audit) {}

    public function draft(int $actor, array $input, ?int $template = null): int
    {
        abort_unless($this->access->global($actor, 'workflow.manage'), 403);
        $steps = $input['steps'];
        if ($steps === [] || count($steps) > 3 || array_diff($steps, ['review', 'approve']) !== [] || end($steps) !== 'approve') {
            throw ValidationException::withMessages(['steps' => 'Chọn 1–3 bước, bước cuối phải phê duyệt toàn quyền.']);
        }

        return DB::transaction(function () use ($actor, $input, $template, $steps): int {
            $now = now('UTC');
            $revision = 1;
            if ($template === null) {
                $template = (int) DB::table('workflow_templates')->insertGetId(['code' => $input['code'], 'name' => $input['name'], 'state' => 'draft', 'created_at' => $now, 'updated_at' => $now]);
            } else {
                abort_unless(DB::table('workflow_templates')->where('id', $template)->lockForUpdate()->first() !== null, 404);
                $last = (int) DB::table('workflow_versions')->where('template_id', $template)->max('revision');
                if ($last !== (int) ($input['revision'] ?? 0)) {
                    throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi.']);
                }
                $revision = $last + 1;
                DB::table('workflow_versions')->where('template_id', $template)->where('state', 'draft')->update(['state' => 'retired', 'updated_at' => $now]);
            }
            $version = (int) DB::table('workflow_versions')->insertGetId(['template_id' => $template, 'revision' => $revision, 'state' => 'draft', 'definition' => json_encode(['steps' => $steps, 'author_id' => $actor, 'approval_reference' => null], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now]);
            $this->audit->record($actor, 'workflow.template_draft', 'workflow_version', (string) $version);

            return $version;
        });
    }

    public function publish(int $actor, int $version, string $reference): void
    {
        abort_unless($this->access->global($actor, 'workflow.manage'), 403);
        DB::transaction(function () use ($actor, $version, $reference): void {
            $row = DB::table('workflow_versions')->where('id', $version)->first();
            abort_if($row === null, 404);
            DB::table('workflow_templates')->where('id', $row->template_id)->lockForUpdate()->first();
            $row = DB::table('workflow_versions')->where('id', $version)->lockForUpdate()->first();
            abort_unless($row !== null && $row->state === 'draft', 409);
            $definition = json_decode((string) $row->definition, true, 512, JSON_THROW_ON_ERROR);
            abort_unless($actor !== (int) $definition['author_id'], 403);
            $definition['approval_reference'] = $reference;
            $definition['approved_by'] = $actor;
            $now = now('UTC');
            DB::table('workflow_versions')->where('template_id', $row->template_id)->where('state', 'published')->update(['state' => 'retired', 'updated_at' => $now]);
            DB::table('workflow_versions')->where('id', $version)->update(['state' => 'published', 'definition' => json_encode($definition, JSON_THROW_ON_ERROR), 'updated_at' => $now]);
            DB::table('workflow_templates')->where('id', $row->template_id)->update(['state' => 'active', 'updated_at' => $now]);
            $this->audit->record($actor, 'workflow.template_publish', 'workflow_version', (string) $version);
        });
    }

    private function version(int $id, bool $pinned): stdClass
    {
        $row = DB::table('workflow_versions')->where('id', $id)->first();
        abort_unless($row !== null && ($row->state === 'published' || ($pinned && $row->state === 'retired')), 409);
        $definition = json_decode((string) $row->definition, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(! empty($definition['approval_reference']), 409);

        return $row;
    }

    public function requireVersion(int $version, bool $pinned = false): void
    {
        $this->version($version, $pinned);
    }

    public function start(int $version, int $result, int $revision, int $cycle): void
    {
        abort_unless(DB::connection()->transactionLevel() > 0, 409);
        $this->version($version, true);
        $now = now('UTC');
        DB::table('workflow_instances')->insert(['workflow_version_id' => $version, 'resource_type' => 'evaluation_result', 'resource_id' => $result, 'resource_revision' => $revision, 'cycle_id' => $cycle, 'state' => 'pending', 'current_step' => 1, 'lock_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function status(int $result): array
    {
        $row = DB::table('workflow_instances')->where('resource_type', 'evaluation_result')->where('resource_id', $result)->first();
        if ($row === null) {
            return [];
        }
        $version = $this->version((int) $row->workflow_version_id, true);
        $definition = json_decode((string) $version->definition, true, 512, JSON_THROW_ON_ERROR);

        return ['id' => (int) $row->id, 'state' => $row->state, 'step' => $row->current_step, 'lock_version' => (int) $row->lock_version, 'steps' => $definition['steps'], 'actions' => DB::table('workflow_actions')->where('instance_id', $row->id)->orderBy('sequence_no')->get(['sequence_no', 'step_no', 'actor_id', 'decision', 'reason', 'acted_at'])->all()];
    }

    public function cancel(int $actor, int $result, string $reason): void
    {
        abort_unless(DB::connection()->transactionLevel() > 0 && $this->access->global($actor, 'scoring.publish'), 403);
        $row = DB::table('workflow_instances')->where('resource_type', 'evaluation_result')->where('resource_id', $result)->lockForUpdate()->first();
        if ($row === null) {
            return;
        }
        abort_unless(in_array($row->state, ['pending', 'approved'], true), 409);
        $sequence = (int) DB::table('workflow_actions')->where('instance_id', $row->id)->max('sequence_no') + 1;
        $now = now('UTC');
        DB::table('workflow_actions')->insert(['instance_id' => $row->id, 'sequence_no' => $sequence, 'step_no' => $row->current_step ?? $sequence, 'actor_id' => $actor, 'decision' => 'cancel', 'reason' => $reason, 'acted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('workflow_instances')->where('id', $row->id)->update(['state' => 'cancelled', 'current_step' => null, 'lock_version' => (int) $row->lock_version + 1, 'updated_at' => $now]);
        $this->audit->record($actor, 'workflow.cancel', 'evaluation_result', (string) $result);
    }

    public function decide(int $actor, int $result, int $employee, int $creator, int $lockVersion, string $decision, ?string $reason): string
    {
        abort_unless(DB::connection()->transactionLevel() > 0, 409);
        $row = DB::table('workflow_instances')->where('resource_type', 'evaluation_result')->where('resource_id', $result)->lockForUpdate()->first();
        abort_unless($row !== null && $row->state === 'pending', 409);
        if ((int) $row->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['lock_version' => 'Luồng duyệt đã thay đổi.']);
        }
        $version = $this->version((int) $row->workflow_version_id, true);
        $definition = json_decode((string) $version->definition, true, 512, JSON_THROW_ON_ERROR);
        $step = (int) $row->current_step;
        $permission = $definition['steps'][$step - 1] ?? null;
        $scope = $this->access->employeeIds($actor, 'workflow.review');
        $allowed = $permission === 'approve' ? $this->access->global($actor, 'workflow.approve') : ($permission === 'review' && ($scope === null || in_array($employee, $scope, true)));
        abort_unless($allowed && $actor !== $creator && (int) DB::table('users')->where('id', $actor)->value('employee_id') !== $employee, 403);
        abort_if(DB::table('workflow_actions')->where('instance_id', $row->id)->where('actor_id', $actor)->exists(), 403, 'Each step requires a distinct actor.');
        abort_unless(in_array($decision, ['approve', 'reject'], true) && ($decision !== 'reject' || trim((string) $reason) !== ''), 422);
        $state = $decision === 'reject' ? 'rejected' : ($step === count($definition['steps']) ? 'approved' : 'pending');
        $now = now('UTC');
        DB::table('workflow_actions')->insert(['instance_id' => $row->id, 'sequence_no' => $step, 'step_no' => $step, 'actor_id' => $actor, 'decision' => $decision, 'reason' => $reason, 'acted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('workflow_instances')->where('id', $row->id)->update(['state' => $state, 'current_step' => $state === 'pending' ? $step + 1 : null, 'lock_version' => $lockVersion + 1, 'updated_at' => $now]);
        $this->audit->record($actor, 'workflow.'.$decision, 'evaluation_result', (string) $result);

        return $state;
    }
}
