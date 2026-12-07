<?php

namespace App\Modules\Scoring\Application;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Scoring\Domain\RuleDefinition;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class RuleService
{
    public function __construct(private RuleDefinition $definition, private AccessControl $access, private AuditWriter $audit) {}

    public function draft(int $actor, array $input, ?int $rule = null): int
    {
        abort_unless($this->access->global($actor, 'scoring.manage'), 403);
        $definition = $this->definition->validate($input['definition']);

        return DB::transaction(function () use ($actor, $input, $rule, $definition): int {
            $now = now('UTC');
            $revision = 1;
            if ($rule === null) {
                $rule = (int) DB::table('scoring_rules')->insertGetId(['code' => $input['code'], 'name' => $input['name'], 'state' => 'draft', 'created_at' => $now, 'updated_at' => $now]);
            } else {
                abort_unless(DB::table('scoring_rules')->where('id', $rule)->lockForUpdate()->first() !== null, 404);
                $last = (int) DB::table('scoring_rule_versions')->where('rule_id', $rule)->max('revision');
                if ($last !== (int) ($input['revision'] ?? 0)) {
                    throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi.']);
                }
                $revision = $last + 1;
                DB::table('scoring_rule_versions')->where('rule_id', $rule)->where('state', 'draft')->update(['state' => 'retired', 'updated_at' => $now]);
            }
            $version = (int) DB::table('scoring_rule_versions')->insertGetId(['rule_id' => $rule, 'revision' => $revision, 'formula_kind' => $definition['kind'], 'config' => json_encode(['definition' => $definition, 'author_id' => $actor, 'approval_reference' => null], JSON_THROW_ON_ERROR), 'rounding_policy' => json_encode($definition['rounding'], JSON_THROW_ON_ERROR), 'state' => 'draft', 'created_at' => $now, 'updated_at' => $now]);
            foreach ($definition['ratings'] as $i => $rating) {
                DB::table('rating_bands')->insert(['rule_version_id' => $version, 'ordinal' => $i + 1, 'rating_code' => $rating['code'], 'label' => $rating['label'], 'lower_bound' => $rating['lower'], 'lower_inclusive' => $definition['kind'] !== 'matrix', 'upper_inclusive' => false, 'condition_config' => json_encode(['attitude_lower' => $rating['attitude_lower']], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->audit->record($actor, 'scoring.rule_draft', 'rule_version', (string) $version);

            return $version;
        });
    }

    public function publish(int $actor, int $version, string $reference): void
    {
        abort_unless($this->access->global($actor, 'scoring.publish'), 403);
        DB::transaction(function () use ($actor, $version, $reference): void {
            $row = DB::table('scoring_rule_versions')->where('id', $version)->first();
            abort_if($row === null, 404);
            DB::table('scoring_rules')->where('id', $row->rule_id)->lockForUpdate()->first();
            $row = DB::table('scoring_rule_versions')->where('id', $version)->lockForUpdate()->first();
            abort_unless($row !== null && $row->state === 'draft', 409);
            $config = json_decode((string) $row->config, true, 512, JSON_THROW_ON_ERROR);
            abort_unless($actor !== (int) $config['author_id'], 403, 'A different authorized actor must publish.');
            $this->definition->validate($config['definition']);
            $config['approval_reference'] = $reference;
            $config['approved_by'] = $actor;
            $now = now('UTC');
            DB::table('scoring_rule_versions')->where('rule_id', $row->rule_id)->where('state', 'published')->update(['state' => 'retired', 'updated_at' => $now]);
            DB::table('scoring_rule_versions')->where('id', $version)->update(['state' => 'published', 'config' => json_encode($config, JSON_THROW_ON_ERROR), 'published_at' => $now, 'updated_at' => $now]);
            DB::table('scoring_rules')->where('id', $row->rule_id)->update(['state' => 'active', 'updated_at' => $now]);
            $this->audit->record($actor, 'scoring.rule_publish', 'rule_version', (string) $version);
        });
    }

    public function version(int $id, bool $pinned = false): stdClass
    {
        $row = DB::table('scoring_rule_versions')->where('id', $id)->whereNotNull('published_at')->first();
        abort_unless($row !== null && ($row->state === 'published' || ($pinned && $row->state === 'retired')), 409, 'No approved scoring rule.');
        $config = json_decode((string) $row->config, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(! empty($config['approval_reference']), 409);

        return $row;
    }
}
