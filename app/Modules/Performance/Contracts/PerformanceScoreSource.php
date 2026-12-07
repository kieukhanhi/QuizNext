<?php

namespace App\Modules\Performance\Contracts;

interface PerformanceScoreSource
{
    /** @return array{id:int,revision:int,score:string}|null */
    public function approvedScore(int $participant): ?array;
}
