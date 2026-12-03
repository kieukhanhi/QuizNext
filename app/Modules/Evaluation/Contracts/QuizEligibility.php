<?php

namespace App\Modules\Evaluation\Contracts;

interface QuizEligibility
{
    /** @return list<array<string, mixed>> */
    public function forEmployee(int $employee): array;

    /** @return array<string, mixed> */
    public function participant(int $participant): array;

    /** @return array<string, mixed> */
    public function publishedCycle(int $cycle): array;

    public function lockCycle(int $cycle): void;
}
