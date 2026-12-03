<?php

namespace App\Modules\Quiz\Application;

use App\Modules\Evaluation\Contracts\EvaluationContext;
use App\Modules\Evaluation\Contracts\QuizEligibility;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\QuestionBank\Contracts\QuestionPool;
use App\Shared\Infrastructure\AuditWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class AttemptService
{
    public function __construct(private EvaluationContext $context, private QuizEligibility $eligibility, private QuestionPool $pool, private AccessControl $access, private AuditWriter $audit) {}

    private function own(int $actor, int $employee, int $participant): array
    {
        $scope = $this->access->employeeIds($actor, 'quiz.take');
        abort_unless($employee > 0 && ($scope === null || in_array($employee, $scope, true)), 403);
        $p = $this->eligibility->participant($participant);
        abort_unless((int) $p['employee_id'] === $employee, 404);

        return $p;
    }

    private function ownedAttempt(int $actor, int $employee, int $attempt): stdClass
    {
        $row = DB::table('exam_attempts')->where('id', $attempt)->where('origin', 'native')->first();
        abort_if($row === null, 404);
        $this->own($actor, $employee, (int) $row->participant_id);

        return $row;
    }

    private function timestamp(): string
    {
        return now('UTC')->format('Y-m-d H:i:s.u');
    }

    private function locked(int $actor, int $employee, int $attempt): stdClass
    {
        $row = $this->ownedAttempt($actor, $employee, $attempt);
        $this->eligibility->lockCycle((int) $row->cycle_id);
        $locked = DB::table('exam_attempts')->where('id', $attempt)->lockForUpdate()->first();
        abort_if($locked === null, 404);

        return $locked;
    }

    public function start(int $actor, int $employee, int $participant, int $versionId): int
    {
        return DB::transaction(function () use ($actor, $employee, $participant, $versionId): int {
            $p = $this->own($actor, $employee, $participant);
            $cycle = (int) $p['cycle_id'];
            $context = $this->context->requireOpenComponent($participant, $cycle, 'knowledge');
            $version = DB::table('exam_versions')->where('id', $versionId)->where('cycle_id', $cycle)->where('state', 'published')->first();
            abort_if($version === null, 404);
            abort_unless(DB::table('exams')->where('id', $version->exam_id)->where('state', 'published')->exists(), 409);
            $groups = DB::table('exam_version_groups')->where('exam_version_id', $versionId)->pluck('group_id')->map(fn ($id) => (int) $id)->all();
            abort_unless($groups === [] || ($p['group_id'] !== null && in_array((int) $p['group_id'], $groups, true)), 403);
            $now = $this->timestamp();
            abort_unless($now >= $version->opens_at && $now < $version->closes_at, 409, 'Exam is not open.');
            $prior = DB::table('exam_attempts')->where('participant_id', $participant)->orderByDesc('attempt_no')->lockForUpdate()->first();
            $grant = null;
            if ($prior !== null) {
                if ($prior->state === 'in_progress') {
                    abort_unless((int) $prior->exam_version_id === $versionId, 409);

                    return (int) $prior->id;
                }
                $grant = DB::table('retake_grants')->where('participant_id', $participant)->where('prior_attempt_id', $prior->id)->where('state', 'granted')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))->lockForUpdate()->first();
                abort_unless($grant !== null && (int) $prior->exam_version_id === $versionId, 409, 'No retake authorization.');
            }
            $deadline = min(CarbonImmutable::parse($now, 'UTC')->addSeconds((int) $version->duration_seconds)->format('Y-m-d H:i:s.u'), (string) $version->closes_at, (string) $context['window']['ends_at']);
            abort_unless($deadline > $now, 409);
            $policy = json_decode((string) $version->policy, true, 512, JSON_THROW_ON_ERROR);
            $selected = [];
            foreach ($policy['pools'] as $pool) {
                $versions = $pool['versions'];
                shuffle($versions);
                $selected = [...$selected, ...array_slice($versions, 0, (int) $pool['count'])];
            }
            abort_unless($selected !== [] && count($selected) === count(array_unique($selected)), 409);
            shuffle($selected);
            $id = (int) DB::table('exam_attempts')->insertGetId(['participant_id' => $participant, 'cycle_id' => $cycle, 'exam_version_id' => $versionId, 'attempt_no' => $prior === null ? 1 : (int) $prior->attempt_no + 1, 'state' => 'in_progress', 'origin' => 'native', 'started_at' => $now, 'deadline_at' => $deadline, 'lock_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($selected as $index => $questionVersion) {
                $q = $this->pool->snapshot((int) $questionVersion);
                $qid = DB::table('attempt_questions')->insertGetId(['attempt_id' => $id, 'question_version_id' => $questionVersion, 'ordinal' => $index + 1, 'prompt' => $q['prompt'], 'category_label' => $q['category_label'], 'difficulty' => $q['difficulty'], 'question_type' => 'single_choice', 'prompt_file_id' => $q['prompt_file_id'], 'max_points' => 1, 'snapshot_quality' => 'complete', 'created_at' => $now, 'updated_at' => $now]);
                $options = $q['options'];
                shuffle($options);
                foreach ($options as $ordinal => $option) {
                    DB::table('attempt_options')->insert(['attempt_question_id' => $qid, 'ordinal' => $ordinal + 1, 'label' => $option['label'], 'is_correct' => $option['is_correct'], 'file_id' => null, 'created_at' => $now, 'updated_at' => $now]);
                }
                DB::table('attempt_answers')->insert(['attempt_id' => $id, 'attempt_question_id' => $qid, 'answer_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
            if ($grant !== null) {
                DB::table('retake_grants')->where('id', $grant->id)->update(['state' => 'consumed', 'consumed_attempt_id' => $id, 'updated_at' => $now]);
            }
            $this->audit->record($actor, 'quiz.start', 'attempt', (string) $id);

            return $id;
        });
    }

    public function view(int $actor, int $employee, int $attempt): array
    {
        $row = $this->ownedAttempt($actor, $employee, $attempt);
        $questions = DB::table('attempt_questions as q')->join('attempt_answers as a', 'a.attempt_question_id', '=', 'q.id')->where('q.attempt_id', $attempt)->orderBy('q.ordinal')->get(['q.id', 'q.ordinal', 'q.prompt', 'q.prompt_file_id', 'a.selected_option_id', 'a.answer_version']);
        $options = DB::table('attempt_options')->whereIn('attempt_question_id', $questions->pluck('id'))->orderBy('ordinal')->get(['id', 'attempt_question_id', 'label'])->groupBy('attempt_question_id');

        return [
            'attempt' => ['id' => (int) $row->id, 'state' => $row->state, 'attempt_no' => (int) $row->attempt_no, 'deadline_at' => $row->deadline_at],
            'server_now' => $this->timestamp(),
            'questions' => $questions->map(fn ($q) => ['id' => (int) $q->id, 'ordinal' => (int) $q->ordinal, 'prompt' => $q->prompt, 'selected_option_id' => $q->selected_option_id, 'answer_version' => (int) $q->answer_version, 'image_url' => $q->prompt_file_id === null ? null : '/quiz/attempts/'.$attempt.'/images/'.$q->id, 'options' => $options->get($q->id, collect())->values()]),
            'result' => $row->state === 'published' ? DB::table('knowledge_results')->where('attempt_id', $attempt)->first(['question_count', 'correct_count', 'percentage']) : null,
        ];
    }

    public function imageFile(int $actor, int $employee, int $attempt, int $question): int
    {
        $this->ownedAttempt($actor, $employee, $attempt);
        $file = DB::table('attempt_questions')->where('attempt_id', $attempt)->where('id', $question)->value('prompt_file_id');
        abort_if($file === null, 404);

        return (int) $file;
    }

    public function save(int $actor, int $employee, int $attempt, array $input): array
    {
        return DB::transaction(function () use ($actor, $employee, $attempt, $input): array {
            $row = $this->locked($actor, $employee, $attempt);
            $now = $this->timestamp();
            abort_unless($row->state === 'in_progress' && $now < $row->deadline_at, 409, 'Attempt closed.');
            $this->context->requireOpenComponent((int) $row->participant_id, (int) $row->cycle_id, 'knowledge');
            $answer = DB::table('attempt_answers')->where('attempt_id', $attempt)->where('attempt_question_id', $input['question_id'])->lockForUpdate()->first();
            abort_if($answer === null, 404);
            $option = $input['option_id'] ?? null;
            abort_unless($option === null || DB::table('attempt_options')->where('id', $option)->where('attempt_question_id', $input['question_id'])->exists(), 422);
            if ((int) $answer->answer_version !== (int) $input['answer_version']) {
                if (($answer->selected_option_id === null ? null : (int) $answer->selected_option_id) === ($option === null ? null : (int) $option)) {
                    return ['answer_version' => (int) $answer->answer_version, 'selected_option_id' => $option];
                }
                abort(409, 'Answer version conflict; reload the saved answer.');
            }
            $version = (int) $answer->answer_version + 1;
            DB::table('attempt_answers')->where('id', $answer->id)->update(['selected_option_id' => $option, 'answer_version' => $version, 'saved_at' => $now, 'updated_at' => $now]);
            DB::table('exam_attempts')->where('id', $attempt)->update(['last_saved_at' => $now, 'updated_at' => $now]);

            return ['answer_version' => $version, 'selected_option_id' => $option];
        });
    }

    private function finalize(stdClass $row, ?int $actor, bool $expired): void
    {
        if ($row->state !== 'in_progress') {
            return;
        }
        $id = (int) $row->id;
        $now = $this->timestamp();
        $answers = DB::table('attempt_answers as a')->leftJoin('attempt_options as o', 'o.id', '=', 'a.selected_option_id')->where('a.attempt_id', $id)->get(['a.id', 'o.is_correct']);
        $count = $answers->count();
        abort_unless($count > 0, 409);
        $correct = 0;
        foreach ($answers as $answer) {
            $points = $answer->is_correct ? 1 : 0;
            $correct += $points;
            DB::table('attempt_answers')->where('id', $answer->id)->update(['awarded_points' => $points, 'updated_at' => $now]);
        }
        DB::table('knowledge_results')->insert(['attempt_id' => $id, 'question_count' => $count, 'correct_count' => $correct, 'raw_score' => $correct, 'max_score' => $count, 'percentage' => number_format($correct * 100 / $count, 6, '.', ''), 'grading_version' => 'single-choice-v1', 'computed_at' => $now, 'origin' => 'native', 'quality' => 'complete', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('exam_attempts')->where('id', $id)->update(['state' => $expired ? 'expired' : 'graded', 'finalized_at' => $now, 'lock_version' => (int) $row->lock_version + 1, 'updated_at' => $now]);
        $this->audit->record($actor, $expired ? 'quiz.expire' : 'quiz.submit_grade', 'attempt', (string) $id);
    }

    public function submit(int $actor, int $employee, int $attempt): void
    {
        DB::transaction(function () use ($actor, $employee, $attempt): void {
            $row = $this->locked($actor, $employee, $attempt);
            $expired = $this->timestamp() >= $row->deadline_at;
            if ($row->state === 'in_progress' && ! $expired) {
                $this->context->requireOpenComponent((int) $row->participant_id, (int) $row->cycle_id, 'knowledge');
            }
            $this->finalize($row, $actor, $expired);
        });
    }

    public function expireDue(int $limit = 100): int
    {
        $ids = DB::table('exam_attempts')->where('origin', 'native')->where('state', 'in_progress')->where('deadline_at', '<=', $this->timestamp())->orderBy('id')->limit($limit)->pluck('id');
        $count = 0;
        foreach ($ids as $id) {
            $count += DB::transaction(function () use ($id): int {
                $row = DB::table('exam_attempts')->where('id', $id)->first();
                if ($row === null) {
                    return 0;
                }
                $this->eligibility->lockCycle((int) $row->cycle_id);
                $row = DB::table('exam_attempts')->where('id', $id)->lockForUpdate()->first();
                if ($row === null || $row->state !== 'in_progress' || $row->deadline_at > $this->timestamp()) {
                    return 0;
                }
                $this->finalize($row, null, true);

                return 1;
            });
        }

        return $count;
    }

    public function retake(int $actor, int $attempt, string $reason): void
    {
        abort_unless($this->access->global($actor, 'quiz.manage'), 403);
        DB::transaction(function () use ($actor, $attempt, $reason): void {
            $row = DB::table('exam_attempts')->where('id', $attempt)->where('origin', 'native')->first();
            abort_if($row === null, 404);
            $this->eligibility->lockCycle((int) $row->cycle_id);
            $this->context->requireOpenComponent((int) $row->participant_id, (int) $row->cycle_id, 'knowledge');
            $row = DB::table('exam_attempts')->where('id', $attempt)->lockForUpdate()->first();
            abort_unless($row !== null && in_array($row->state, ['graded', 'expired', 'published'], true), 409);
            $latest = DB::table('exam_attempts')->where('participant_id', $row->participant_id)->max('attempt_no');
            abort_unless((int) $latest === (int) $row->attempt_no, 409);
            $end = DB::table('exam_versions')->where('id', $row->exam_version_id)->value('closes_at');
            abort_unless(is_string($end) && $end > $this->timestamp(), 409);
            if (DB::table('retake_grants')->where('prior_attempt_id', $attempt)->where('state', 'granted')->exists()) {
                throw ValidationException::withMessages(['reason' => 'Đã có quyền thi lại chưa sử dụng.']);
            }
            DB::table('retake_grants')->insert(['participant_id' => $row->participant_id, 'prior_attempt_id' => $attempt, 'granted_by' => $actor, 'reason' => $reason, 'state' => 'granted', 'expires_at' => $end, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($actor, 'quiz.retake_grant', 'attempt', (string) $attempt);
        });
    }

    public function release(int $actor, int $attempt): void
    {
        abort_unless($this->access->global($actor, 'quiz.manage'), 403);
        DB::transaction(function () use ($actor, $attempt): void {
            $row = DB::table('exam_attempts')->where('id', $attempt)->where('origin', 'native')->first();
            abort_if($row === null, 404);
            $this->eligibility->lockCycle((int) $row->cycle_id);
            $row = DB::table('exam_attempts')->where('id', $attempt)->lockForUpdate()->first();
            abort_unless($row !== null && in_array($row->state, ['graded', 'expired', 'published'], true), 409);
            $end = DB::table('exam_versions')->where('id', $row->exam_version_id)->value('closes_at');
            abort_unless(is_string($end) && $end <= $this->timestamp(), 409, 'Release only after exam closes.');
            if ($row->state !== 'published') {
                DB::table('exam_attempts')->where('id', $attempt)->update(['state' => 'published', 'updated_at' => now()]);
                $this->audit->record($actor, 'quiz.release', 'attempt', (string) $attempt);
            }
        });
    }
}
