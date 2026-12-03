<?php

namespace App\Modules\Workflow;

use App\Modules\Workflow\Application\WorkflowService;
use App\Modules\Workflow\Contracts\ResultWorkflow;
use Illuminate\Support\ServiceProvider;

final class WorkflowServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ResultWorkflow::class, WorkflowService::class);
    }
}
