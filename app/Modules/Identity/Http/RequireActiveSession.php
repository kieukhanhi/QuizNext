<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Modules\Organization\Contracts\EmployeeDirectory;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class RequireActiveSession
{
    public function __construct(private EmployeeDirectory $directory, private AccessControl $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $now = time();
        $started = $request->session()->get('identity.started');
        $last = $request->session()->get('identity.last');
        $version = $request->session()->get('identity.version');
        $idle = $user instanceof User && $this->access->global((int) $user->id, 'identity.manage') ? 1800 : 3600;
        if (! $user instanceof User || $user->state !== 'active' || $user->password_reset_required
            || $version !== (int) $user->auth_version || ! is_int($started) || ! is_int($last)
            || $now - $started >= 43200 || $now - $last >= $idle
            || ($user->employee_id !== null && ! $this->directory->canAuthenticate((int) $user->employee_id))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }
        $request->session()->put('identity.last', $now);
        $actor = (int) $user->id;
        $quizScope = $this->access->employeeIds($actor, 'quiz.take');
        Inertia::share('identity', [
            'login' => $user->login,
            'canRead' => $this->access->employeeIds($actor, 'organization.read') !== [],
            'canManage' => $this->access->global($actor, 'organization.manage'),
            'canIdentity' => $this->access->global($actor, 'identity.manage'),
            'canQuestionBank' => $this->access->global($actor, 'question_bank.manage'),
            'canQuizManage' => $this->access->global($actor, 'quiz.manage'),
            'canQuizTake' => $user->employee_id !== null && ($quizScope === null || in_array((int) $user->employee_id, $quizScope, true)),
            'canAssessmentManage' => $this->access->global($actor, 'assessment.manage'),
            'canAssessment' => $this->access->employeeIds($actor, 'assessment.read') !== [],
            'canPerformance' => $this->access->employeeIds($actor, 'performance.read') !== [],
            'canScoringManage' => $this->access->global($actor, 'scoring.manage'),
            'canWorkflowManage' => $this->access->global($actor, 'workflow.manage'),
            'canScoringRead' => $this->access->employeeIds($actor, 'scoring.read') !== [],
            'canPassportManage' => $this->access->global($actor, 'passport.manage'),
            'canPassport' => $this->access->employeeIds($actor, 'passport.read') !== [],
            'canNotificationManage' => $this->access->global($actor, 'notification.manage'),
            'canSupport' => $this->access->employeeIds($actor, 'support.read') !== [],
            'canReporting' => $this->access->employeeIds($actor, 'reporting.read') !== [],
            'canEvaluation' => $this->access->employeeIds($actor, 'evaluation.read') !== [],
            'canProfile' => $user->employee_id !== null && $this->access->employeeIds($actor, 'profile.read') !== [],
        ]);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
