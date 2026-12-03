<?php

namespace App\Modules\Notification;

use App\Modules\Notification\Application\NotificationService;
use App\Modules\Notification\Contracts\Notify;
use Illuminate\Support\ServiceProvider;

final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Notify::class, NotificationService::class);
    }
}
