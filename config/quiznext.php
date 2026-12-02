<?php

return [
    'phase' => '05-core',
    'business_timezone' => env('QUIZNEXT_BUSINESS_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'providers' => [
        App\Modules\Identity\IdentityServiceProvider::class,
        App\Modules\Organization\OrganizationServiceProvider::class,
        App\Modules\Evaluation\EvaluationServiceProvider::class,
        App\Modules\QuestionBank\QuestionBankServiceProvider::class,
        App\Modules\Quiz\QuizServiceProvider::class,
        App\Modules\Assessment\AssessmentServiceProvider::class,
        App\Modules\Performance\PerformanceServiceProvider::class,
        App\Modules\Scoring\ScoringServiceProvider::class,
        App\Modules\Workflow\WorkflowServiceProvider::class,
        App\Modules\Passport\PassportServiceProvider::class,
        App\Modules\Notification\NotificationServiceProvider::class,
        App\Modules\Support\SupportServiceProvider::class,
        App\Modules\Reporting\ReportingServiceProvider::class,
    ],
];
