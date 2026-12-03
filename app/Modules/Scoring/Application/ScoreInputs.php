<?php

namespace App\Modules\Scoring\Application;

use App\Modules\Assessment\Contracts\AttitudeScoreSource;
use App\Modules\Performance\Contracts\PerformanceScoreSource;
use App\Modules\Quiz\Contracts\KnowledgeScoreSource;
use Illuminate\Validation\ValidationException;

final class ScoreInputs
{
    public function __construct(private KnowledgeScoreSource $knowledge, private AttitudeScoreSource $attitude, private PerformanceScoreSource $performance) {}

    public function collect(int $participant, array $context, array $rule, ?int $selectedKnowledge): array
    {
        $rows = [];
        foreach (['knowledge', 'attitude', 'performance'] as $key) {
            if (! in_array($key, $context['components'], true)) {
                $rows[$key] = ['state' => 'disabled'];
            } elseif (in_array($key, $context['exemptions'], true)) {
                $rows[$key] = ['state' => 'exempt'];
            } elseif ($key === 'knowledge') {
                $source = $this->knowledge->releasedScores($participant);
                if (! $source['ready']) {
                    $rows[$key] = ['state' => 'missing'];

                    continue;
                }
                $attempts = $source['attempts'];
                $selected = null;
                if ($rule['retake'] === 'latest') {
                    $selected = $attempts[count($attempts) - 1];
                } elseif ($rule['retake'] === 'best') {
                    foreach ($attempts as $attempt) {
                        if ($selected === null || (float) $attempt['score'] >= (float) $selected['score']) {
                            $selected = $attempt;
                        }
                    }
                } else {
                    foreach ($attempts as $attempt) {
                        if ($attempt['id'] === $selectedKnowledge) {
                            $selected = $attempt;
                        }
                    }
                    if ($selectedKnowledge !== null && $selected === null) {
                        throw ValidationException::withMessages(['knowledge_result_id' => 'Kết quả kiến thức không thuộc người tham gia hoặc chưa phát hành.']);
                    }
                }
                $rows[$key] = $selected === null ? ['state' => 'missing', 'available' => $attempts] : ['state' => 'ready', ...$selected, 'available' => $attempts];
            } else {
                $source = $key === 'attitude' ? $this->attitude->approvedScore($participant) : $this->performance->approvedScore($participant);
                $rows[$key] = $source === null ? ['state' => 'missing'] : ['state' => 'ready', ...$source];
            }
        }

        return $rows;
    }
}
