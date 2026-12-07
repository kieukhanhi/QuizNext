<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Identity\Infrastructure\DatabaseAccessControl;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AccessControl::class, DatabaseAccessControl::class);
    }
}
