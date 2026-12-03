<?php

namespace App\Modules\Performance\Contracts;

interface PerformanceProgress
{
    public function hasPending(int $cycle): bool;
}
