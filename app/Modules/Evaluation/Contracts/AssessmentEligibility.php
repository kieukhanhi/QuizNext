<?php

namespace App\Modules\Evaluation\Contracts;

interface AssessmentEligibility
{
    /** @return array<string, mixed> */
    public function requireParticipant(int $participant, string $component, bool $approval = false): array;

    /** @return list<array<string, mixed>> */
    public function candidates(string $component, ?array $employeeIds, ?int $cycle): array;

    public function resolveParticipant(int $cycle, string $employeeCode): int;
}
