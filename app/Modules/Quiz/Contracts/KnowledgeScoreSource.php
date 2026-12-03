<?php

namespace App\Modules\Quiz\Contracts;

interface KnowledgeScoreSource
{
    /** @return array{ready:bool,attempts:list<array{id:int,attempt_no:int,score:string}>} */
    public function releasedScores(int $participant): array;
}
