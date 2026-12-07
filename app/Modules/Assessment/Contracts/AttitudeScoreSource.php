<?php

namespace App\Modules\Assessment\Contracts;

interface AttitudeScoreSource
{
    /** @return array{id:int,revision:int,score:string,maximum:int,template_version_id:int}|null */
    public function approvedScore(int $participant): ?array;
}
