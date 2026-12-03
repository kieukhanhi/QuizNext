<?php

namespace App\Modules\Notification\Contracts;

interface Notify
{
    public function employee(int $employee, string $event, string $key): void;

    public function user(int $user, string $event, string $key): void;
}
