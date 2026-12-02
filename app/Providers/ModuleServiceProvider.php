<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (config('quiznext.providers', []) as $provider) {
            $this->app->register($provider);
        }
    }
}
