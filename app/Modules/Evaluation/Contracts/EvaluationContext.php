<?php

namespace App\Modules\Evaluation\Contracts;

interface EvaluationContext
{
    /** @return array<string, mixed> */
    public function requireOpenComponent(int $participantId, int $cycleId, string $component): array;
}
