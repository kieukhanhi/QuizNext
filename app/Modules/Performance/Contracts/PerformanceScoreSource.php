<?php

namespace App\Modules\Performance\Contracts;

interface PerformanceScoreSource
{
    /** @return array{revision:int,score:string}|null */
    public function approvedScore(int $participant): ?array;
}
