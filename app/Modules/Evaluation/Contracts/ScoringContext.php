<?php

namespace App\Modules\Evaluation\Contracts;

interface ScoringContext
{
    /** @return array<string, mixed> */
    public function requireReview(int $participant): array;
}
