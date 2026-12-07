<?php

namespace App\Modules\Scoring\Contracts;

interface PublishedScoreSource
{
    /** Canonical read for list/detail/export; caller must authorize employee scope. */
    public function result(int $participant): ?array;
}
