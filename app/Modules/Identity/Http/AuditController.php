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
        abort_unless($identity || $organization, 403);
        $input = $request->validate(['category' => ['nullable', 'in:identity,organization']]);
        $category = $input['category'] ?? null;
        abort_if(($category === 'identity' && ! $identity) || ($category === 'organization' && ! $organization), 403);
        $q = DB::table('audit_logs')->where(function ($query) use ($identity, $organization, $category): void {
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
        ]);
    }
}
