<?php

namespace App\Modules\Quiz\Application;

use App\Modules\Evaluation\Contracts\QuizEligibility;
use App\Modules\QuestionBank\Contracts\QuestionPool;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExamService
{
    public function __construct(private QuizEligibility $eligibility, private QuestionPool $pool, private AuditWriter $audit) {}

    public function publish(int $actor, array $input): int
    {
        return DB::transaction(function () use ($actor, $input): int {
            $cycle = (int) $input['cycle_id'];
            $this->eligibility->lockCycle($cycle);
            $config = $this->eligibility->publishedCycle($cycle);
            $window = $config['components']['knowledge'] ?? null;
            $opens = str_replace('T', ' ', $input['opens_at']).':00.000000';
            $closes = str_replace('T', ' ', $input['closes_at']).':00.000000';
            if (! is_array($window) || $opens < $window['starts_at'] || $closes > $window['ends_at'] || $opens >= $closes || $closes <= now('UTC')->format('Y-m-d H:i:s.u')) {
                throw ValidationException::withMessages(['opens_at' => 'Thời hạn đề phải nằm trong hạng mục kiến thức chưa hết hạn.']);
            }
            $group = isset($input['group_id']) ? (int) $input['group_id'] : null;
            // One published exam per group (or all groups) within a cycle.
            $existing = DB::table('exam_versions as v')->leftJoin('exam_version_groups as g', 'g.exam_version_id', '=', 'v.id')->where('v.cycle_id', $cycle)->where('v.state', 'published');
            if ($group !== null) {
                $existing->where(fn ($q) => $q->whereNull('g.group_id')->orWhere('g.group_id', $group));
            }
            if ($existing->exists()) {
                throw ValidationException::withMessages(['group_id' => 'Đã có đề công bố trùng đối tượng trong kỳ.']);
            }
            $pools = [];
            $seen = [];
            $total = 0;
            foreach ($input['rules'] as $rule) {
                $key = $rule['category_id'].':'.$rule['difficulty'];
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages(['rules' => 'Quy tắc chủ đề/độ khó bị trùng.']);
                }
                $seen[$key] = true;
                $versions = $this->pool->eligibleVersions((int) $rule['category_id'], $rule['difficulty'], $group);
                $count = (int) $rule['question_count'];
                $total += $count;
                if (count($versions) < $count || $total > 100 || count($versions) > 10000) {
                    throw ValidationException::withMessages(['rules' => 'Không đủ câu hỏi hoặc vượt giới hạn 100 câu/đề, 10000 câu/nhóm chọn.']);
                }
                $pools[] = ['versions' => $versions, 'count' => $count];
            }
            $now = now('UTC');
            $exam = (int) DB::table('exams')->insertGetId(['cycle_id' => $cycle, 'code' => $input['code'], 'name' => $input['name'], 'state' => 'published', 'created_at' => $now, 'updated_at' => $now]);
            $version = DB::table('exam_versions')->insertGetId(['exam_id' => $exam, 'cycle_id' => $cycle, 'revision' => 1, 'duration_seconds' => (int) $input['duration_minutes'] * 60, 'opens_at' => $opens, 'closes_at' => $closes, 'policy' => json_encode(['pools' => $pools, 'grading' => 'single-choice-v1'], JSON_THROW_ON_ERROR), 'state' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            if ($group !== null) {
                DB::table('exam_version_groups')->insert(['exam_version_id' => $version, 'group_id' => $group, 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach ($input['rules'] as $rule) {
                DB::table('exam_rules')->insert([...$rule, 'exam_version_id' => $version, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->audit->record($actor, 'quiz.exam_publish', 'exam', (string) $exam);

            return $exam;
        });
    }
}
