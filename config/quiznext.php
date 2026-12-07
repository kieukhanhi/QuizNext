<?php

use App\Modules\Assessment\AssessmentServiceProvider;
use App\Modules\Evaluation\EvaluationServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Notification\NotificationServiceProvider;
use App\Modules\Organization\OrganizationServiceProvider;
use App\Modules\Passport\PassportServiceProvider;
use App\Modules\Performance\PerformanceServiceProvider;
use App\Modules\QuestionBank\QuestionBankServiceProvider;
use App\Modules\Quiz\QuizServiceProvider;
use App\Modules\Reporting\ReportingServiceProvider;
use App\Modules\Scoring\ScoringServiceProvider;
use App\Modules\Support\SupportServiceProvider;
use App\Modules\Workflow\WorkflowServiceProvider;

return [
    'phase' => '05-core',
    'allow_local_mysql_uat' => env('QUIZNEXT_ALLOW_LOCAL_MYSQL_UAT', false),
    'production_ui_enabled' => env('QUIZNEXT_PRODUCTION_UI_ENABLED', false),
    'production_database' => env('QUIZNEXT_PRODUCTION_DATABASE', ''),
    'allow_production_bootstrap' => env('QUIZNEXT_ALLOW_PRODUCTION_BOOTSTRAP', false),
    'business_timezone' => env('QUIZNEXT_BUSINESS_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'providers' => [
        IdentityServiceProvider::class,
        OrganizationServiceProvider::class,
        EvaluationServiceProvider::class,
        QuestionBankServiceProvider::class,
        QuizServiceProvider::class,
        AssessmentServiceProvider::class,
        PerformanceServiceProvider::class,
        ScoringServiceProvider::class,
        WorkflowServiceProvider::class,
        PassportServiceProvider::class,
        NotificationServiceProvider::class,
        SupportServiceProvider::class,
        ReportingServiceProvider::class,
    ],
];
