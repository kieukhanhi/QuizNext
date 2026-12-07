<?php

namespace App\Modules\Support\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Notification\Contracts\Notify;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class SupportController
{
    public function index(Request $request, AccessControl $access): Response
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $scope = $access->employeeIds($actor, 'support.read');
        $manage = $access->global($actor, 'support.manage');
        abort_if($scope === [] && ! $manage, 403);
        $employee = (int) $request->user()->employee_id;
        $group = DB::table('employees')->where('id', $employee)->value('group_id');
        $articles = DB::table('help_articles as a');
        if (! $manage) {
            $articles->where('a.state', 'published')->whereExists(fn ($q) => $q->selectRaw('1')->from('help_article_groups as g')->whereColumn('g.article_id', 'a.id')->where('g.group_id', $group));
        }
        $feedback = DB::table('support_feedback')->whereNotNull('employee_id');
        if (! $manage) {
            $feedback->where('employee_id', $employee);
        }

        return Inertia::render('Support/Index', ['articles' => $articles->orderByDesc('a.id')->paginate(20, ['a.id', 'a.title', 'a.body', 'a.state', 'a.published_at'], 'articles_page'), 'feedback' => $feedback->orderByDesc('id')->paginate(20, ['id', 'body', 'state', 'submitted_at'], 'feedback_page'), 'canManage' => $manage, 'canSend' => $employee > 0, 'groups' => $manage ? DB::table('employee_groups')->where('state', 'active')->get(['id', 'name']) : []]);
    }

    public function article(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'support.manage'), 403);
        $input = $request->validate(['title' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:20000'], 'group_ids' => ['required', 'array', 'list', 'min:1', 'max:100'], 'group_ids.*' => ['required', 'integer', 'distinct', 'exists:employee_groups,id'], 'publish' => ['required', 'boolean']]);
        DB::transaction(function () use ($input, $actor, $audit): void {
            $now = now('UTC');
            $id = DB::table('help_articles')->insertGetId(['title' => $input['title'], 'body' => $input['body'], 'state' => $input['publish'] ? 'published' : 'draft', 'published_at' => $input['publish'] ? $now : null, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($input['group_ids'] as $group) {
                DB::table('help_article_groups')->insert(['article_id' => $id, 'group_id' => $group, 'created_at' => $now, 'updated_at' => $now]);
            }
            $audit->record($actor, 'support.article_create', 'help_article', (string) $id);
        });

        return redirect('/support')->with('status', 'Đã lưu bài trợ giúp.');
    }

    public function transition(Request $request, int $article, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'support.manage'), 403);
        $input = $request->validate(['state' => ['required', 'in:published,archived']]);
        DB::transaction(function () use ($article, $input, $actor, $audit): void {
            $row = DB::table('help_articles')->where('id', $article)->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_unless(($row->state === 'draft' && $input['state'] === 'published') || ($row->state === 'published' && $input['state'] === 'archived'), 409);
            DB::table('help_articles')->where('id', $article)->update(['state' => $input['state'], 'published_at' => $row->published_at ?? now(), 'updated_at' => now()]);
            $audit->record($actor, 'support.article_'.$input['state'], 'help_article', (string) $article);
        });

        return redirect('/support')->with('status', 'Đã cập nhật bài trợ giúp.');
    }

    public function feedback(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $employee = (int) $request->user()->employee_id;
        $scope = $access->employeeIds($actor, 'support.read');
        abort_unless($employee > 0 && ($scope === null || in_array($employee, $scope, true)), 403);
        $input = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        DB::transaction(function () use ($employee, $actor, $input, $audit): void {
            $now = now('UTC');
            $id = DB::table('support_feedback')->insertGetId(['employee_id' => $employee, 'group_id' => DB::table('employees')->where('id', $employee)->value('group_id'), 'body' => $input['body'], 'state' => 'open', 'submitted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            $audit->record($actor, 'support.feedback_create', 'support_feedback', (string) $id);
        });

        return redirect('/support')->with('status', 'Đã gửi phản hồi.');
    }

    public function resolve(Request $request, int $feedback, AccessControl $access, AuditWriter $audit, Notify $notify): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'support.manage'), 403);
        DB::transaction(function () use ($feedback, $actor, $audit, $notify): void {
            $row = DB::table('support_feedback')->where('id', $feedback)->whereNotNull('employee_id')->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_unless($row->state === 'open', 409);
            DB::table('support_feedback')->where('id', $feedback)->update(['state' => 'resolved', 'updated_at' => now()]);
            $notify->employee((int) $row->employee_id, 'support_resolved', (string) $feedback);
            $audit->record($actor, 'support.feedback_resolve', 'support_feedback', (string) $feedback);
        });

        return redirect('/support')->with('status', 'Đã xử lý phản hồi.');
    }
}
