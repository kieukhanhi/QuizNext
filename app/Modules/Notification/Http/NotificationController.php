<?php

namespace App\Modules\Notification\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Notification\Application\NotificationService;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationController
{
    public function index(Request $request): Response
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $rows = DB::table('notifications')->where('user_id', $actor)->orderByDesc('id')->paginate(25)->through(fn ($r) => ['id' => (int) $r->id, 'read_at' => $r->read_at, 'created_at' => $r->created_at, ...json_decode((string) $r->payload, true, 512, JSON_THROW_ON_ERROR)]);

        return Inertia::render('Notification/Inbox', ['notifications' => $rows, 'unread' => DB::table('notifications')->where('user_id', $actor)->whereNull('read_at')->count()]);
    }

    public function read(Request $request, int $notification): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $query = DB::table('notifications')->where('user_id', $actor)->where('id', $notification);
        abort_unless($query->exists(), 404);
        $query->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return redirect('/notifications');
    }

    public function manage(Request $request, AccessControl $access): Response
    {
        abort_unless($access->global((int) $request->user()->getAuthIdentifier(), 'notification.manage'), 403);

        return Inertia::render('Notification/Manage', ['templates' => DB::table('notification_templates')->orderByDesc('id')->paginate(25), 'events' => NotificationService::EVENTS, 'revisions' => DB::table('notification_templates')->groupBy('code')->selectRaw('code, max(revision) as revision')->pluck('revision', 'code'), 'deliveries' => DB::table('notification_deliveries')->orderByDesc('id')->limit(100)->get(['id', 'channel', 'state', 'attempt_count', 'sent_at', 'provider_ref', 'last_error_code']), 'groups' => DB::table('employee_groups')->where('state', 'active')->orderBy('name')->get(['id', 'name'])]);
    }

    public function template(Request $request, NotificationService $service): RedirectResponse
    {
        $input = $request->validate(['code' => ['required', Rule::in(array_keys(NotificationService::EVENTS))], 'revision' => ['required', 'integer', 'min:0'], 'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'], 'body' => ['required', 'string', 'max:10000'], 'activate' => ['required', 'boolean'], 'confirmed' => ['accepted']]);
        $service->template((int) $request->user()->getAuthIdentifier(), $input);

        return redirect('/notifications/manage')->with('status', 'Đã lưu phiên bản mẫu.');
    }

    public function announcement(Request $request, AccessControl $access, NotificationService $service, AuditWriter $audit): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'notification.manage'), 403);
        $input = $request->validate(['group_id' => ['required', 'integer', 'min:1'], 'template_id' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']]);
        DB::transaction(function () use ($input, $service, $audit, $actor): void {
            DB::table('permissions')->where('code', 'notification.manage')->lockForUpdate()->first();
            abort_unless(DB::table('notification_templates')->where('id', $input['template_id'])->where('code', 'announcement')->where('state', 'active')->exists(), 409);
            $users = DB::table('users as u')->join('employees as e', 'e.id', '=', 'u.employee_id')->join('employee_groups as g', 'g.id', '=', 'e.group_id')->where('g.id', $input['group_id'])->where('g.state', 'active')->where('e.employment_status', 'active')->where('u.state', 'active')->where('u.password_reset_required', false)->orderBy('u.id')->limit(501)->pluck('u.id');
            abort_if($users->count() > 500 || $users->isEmpty(), 422, 'Choose a group with 1–500 active accounts.');
            $key = $input['group_id'].':'.$input['template_id'];
            foreach ($users as $user) {
                $service->user((int) $user, 'announcement', $key);
            }
            $audit->record($actor, 'notification.announcement', 'notification_template', (string) $input['template_id']);
        });

        return redirect('/notifications/manage')->with('status', 'Đã tạo thông báo cho nhóm, không gửi trùng phiên bản.');
    }
}
