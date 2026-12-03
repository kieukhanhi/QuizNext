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
        abort_unless($identity || $organization || $evaluation || $quiz || $bank, 403);
        $input = $request->validate(['category' => ['nullable', 'in:identity,organization,evaluation,quiz,question_bank']]);
        $category = $input['category'] ?? null;
        abort_if(($category === 'identity' && ! $identity) || ($category === 'organization' && ! $organization) || ($category === 'evaluation' && ! $evaluation) || ($category === 'quiz' && ! $quiz) || ($category === 'question_bank' && ! $bank), 403);
        $q = DB::table('audit_logs')->where(function ($query) use ($identity, $organization, $evaluation, $quiz, $bank, $category): void {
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
        ]);
    }
}
