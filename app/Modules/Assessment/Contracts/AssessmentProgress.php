<?php

namespace App\Modules\Assessment\Contracts;

interface AssessmentProgress
{
    public function hasPending(int $cycle): bool;
}
