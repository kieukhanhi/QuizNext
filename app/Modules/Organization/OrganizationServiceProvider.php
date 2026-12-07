<?php

namespace App\Modules\Organization;

use App\Modules\Organization\Contracts\EmployeeDirectory;
use App\Modules\Organization\Infrastructure\DatabaseEmployeeDirectory;
use Illuminate\Support\ServiceProvider;

final class OrganizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmployeeDirectory::class, DatabaseEmployeeDirectory::class);
    }
}
