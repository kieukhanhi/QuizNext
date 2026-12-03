<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class AuditController
{
    public function index(Request $request, AccessControl $access, AuditWriter $audit): Response
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $identity = $access->global($actor, 'identity.manage');
        $organization = $access->global($actor, 'organization.manage');
        $evaluation = $access->global($actor, 'evaluation.manage');
        $quiz = $access->global($actor, 'quiz.manage');
        $bank = $access->global($actor, 'question_bank.manage');
        $assessment = $access->global($actor, 'assessment.manage');
        $performance = $access->global($actor, 'performance.manage');
        $scoring = $access->global($actor, 'scoring.manage');
        $workflow = $access->global($actor, 'workflow.manage');
        $passport = $access->global($actor, 'passport.manage');
        $notification = $access->global($actor, 'notification.manage');
        $support = $access->global($actor, 'support.manage');
        $reporting = $access->global($actor, 'reporting.read');
        abort_unless($identity || $organization || $evaluation || $quiz || $bank || $assessment || $performance || $scoring || $workflow || $passport || $notification || $support || $reporting, 403);
        $input = $request->validate(['category' => ['nullable', 'in:identity,organization,evaluation,quiz,question_bank,assessment,performance,scoring,workflow,passport,notification,support,reporting']]);
        $category = $input['category'] ?? null;
        abort_if(($category === 'identity' && ! $identity) || ($category === 'organization' && ! $organization) || ($category === 'evaluation' && ! $evaluation) || ($category === 'quiz' && ! $quiz) || ($category === 'question_bank' && ! $bank) || ($category === 'assessment' && ! $assessment) || ($category === 'performance' && ! $performance) || ($category === 'scoring' && ! $scoring) || ($category === 'workflow' && ! $workflow) || ($category === 'passport' && ! $passport) || ($category === 'notification' && ! $notification) || ($category === 'support' && ! $support) || ($category === 'reporting' && ! $reporting), 403);
        $q = DB::table('audit_logs')->where(function ($query) use ($identity, $organization, $evaluation, $quiz, $bank, $assessment, $performance, $scoring, $workflow, $passport, $notification, $support, $reporting, $category): void {
            if ($reporting && ($category === null || $category === 'reporting')) {
                $query->orWhere('action', 'like', 'reporting.%');
            }
            if ($passport && ($category === null || $category === 'passport')) {
                $query->orWhere('action', 'like', 'passport.%');
            }
            if ($notification && ($category === null || $category === 'notification')) {
                $query->orWhere('action', 'like', 'notification.%');
            }
            if ($support && ($category === null || $category === 'support')) {
                $query->orWhere('action', 'like', 'support.%');
            }
            if ($scoring && ($category === null || $category === 'scoring')) {
                $query->orWhere('action', 'like', 'scoring.%');
            }
            if ($workflow && ($category === null || $category === 'workflow')) {
                $query->orWhere('action', 'like', 'workflow.%');
            }
            if ($assessment && ($category === null || $category === 'assessment')) {
                $query->orWhere('action', 'like', 'assessment.%');
            }
            if ($performance && ($category === null || $category === 'performance')) {
                $query->orWhere('action', 'like', 'performance.%');
            }
            if ($quiz && ($category === null || $category === 'quiz')) {
                $query->orWhere('action', 'like', 'quiz.%');
            }
            if ($bank && ($category === null || $category === 'question_bank')) {
                $query->orWhere('action', 'like', 'question_bank.%');
            }
            if ($evaluation && ($category === null || $category === 'evaluation')) {
                $query->orWhere('action', 'like', 'evaluation.%');
            }
            if ($identity && ($category === null || $category === 'identity')) {
                $query->orWhere('action', 'like', 'identity.%');
            }
            if ($organization && ($category === null || $category === 'organization')) {
                $query->orWhere('action', 'like', 'organization.%');
            }
        });
        $audit->record($actor, 'identity.audit_read', 'audit', null);

        return Inertia::render('Admin/AuditHistory', [
            'events' => $q->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25, ['id', 'occurred_at', 'actor_id', 'action', 'resource_type', 'resource_id', 'outcome', 'reason_code'])->withQueryString(),
            'category' => $category,
            'canIdentity' => $identity,
            'canOrganization' => $organization,
            'canEvaluation' => $evaluation,
            'canQuiz' => $quiz,
            'canBank' => $bank,
            'canAssessment' => $assessment,
            'canPerformance' => $performance,
            'canScoring' => $scoring,
            'canWorkflow' => $workflow,
            'canPassport' => $passport,
            'canNotification' => $notification,
            'canSupport' => $support,
            'canReporting' => $reporting,
        ]);
    }
}
