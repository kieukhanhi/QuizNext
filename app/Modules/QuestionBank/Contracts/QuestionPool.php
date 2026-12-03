<?php

namespace App\Modules\QuestionBank\Contracts;

interface QuestionPool
{
    /** @return list<int> */
    public function eligibleVersions(int $category, string $difficulty, ?int $group): array;

    /** @return array<string, mixed> */
    public function snapshot(int $version): array;
}
