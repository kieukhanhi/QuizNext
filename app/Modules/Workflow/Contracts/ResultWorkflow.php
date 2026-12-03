<?php

namespace App\Modules\Workflow\Contracts;

interface ResultWorkflow
{
    public function requireVersion(int $version, bool $pinned = false): void;

    public function start(int $version, int $result, int $revision, int $cycle): void;

    /** @return array<string, mixed> */
    public function status(int $result): array;

    public function cancel(int $actor, int $result, string $reason): void;

    public function decide(int $actor, int $result, int $employee, int $creator, int $lockVersion, string $decision, ?string $reason): string;
}
