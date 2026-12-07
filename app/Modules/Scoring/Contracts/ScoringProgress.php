<?php

namespace App\Modules\Scoring\Contracts;

interface ScoringProgress
{
    public function readyToLock(int $cycle): bool;
}
