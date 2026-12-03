<?php

namespace App\Modules\Assessment\Application;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TemplateService
{
    public function __construct(private AccessControl $access, private AuditWriter $audit) {}

    public function publish(int $actor, array $input, ?int $template = null): int
    {
        abort_unless($this->access->global($actor, 'assessment.manage'), 403);

        return DB::transaction(function () use ($actor, $input, $template): int {
            $now = now('UTC');
            $revision = 1;
            if ($template === null) {
                $id = (int) DB::table('assessment_templates')->insertGetId(['code' => $input['code'], 'name' => $input['name'], 'state' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            } else {
                $id = $template;
                abort_unless(DB::table('assessment_templates')->where('id', $id)->lockForUpdate()->first() !== null, 404);
                $last = (int) DB::table('assessment_template_versions')->where('template_id', $id)->max('revision');
                if ($last !== (int) ($input['revision'] ?? 0)) {
                    throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi, tải lại biểu mẫu.']);
                }
                $revision = $last + 1;
                DB::table('assessment_templates')->where('id', $id)->update(['code' => $input['code'], 'name' => $input['name'], 'state' => 'active', 'updated_at' => $now]);
                DB::table('assessment_template_versions')->where('template_id', $id)->where('state', 'published')->update(['state' => 'retired', 'updated_at' => $now]);
            }
            $version = DB::table('assessment_template_versions')->insertGetId(['template_id' => $id, 'revision' => $revision, 'state' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($input['criteria'] as $i => $criterion) {
                $scale = array_map(fn ($item) => ['value' => (int) $item['value'], 'label' => trim($item['label'])], $criterion['scale']);
                $values = array_column($scale, 'value');
                if (count(array_unique($values)) !== count($values) || max($values) <= 0) {
                    throw ValidationException::withMessages(['criteria.'.$i.'.scale' => 'Mức điểm phải khác nhau và có mức tối đa dương.']);
                }
                $weight = (int) $criterion['weight'];
                DB::table('assessment_criteria')->insert(['template_version_id' => $version, 'ordinal' => $i + 1, 'prompt' => $criterion['prompt'], 'scale' => json_encode($scale, JSON_THROW_ON_ERROR), 'weight' => $weight, 'max_points' => max($values) * $weight, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->audit->record($actor, 'assessment.template_publish', 'template', (string) $id);

            return $id;
        });
    }
}
