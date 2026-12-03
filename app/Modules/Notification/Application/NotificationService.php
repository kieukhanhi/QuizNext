<?php

namespace App\Modules\Notification\Application;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Notification\Contracts\Notify;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NotificationService implements Notify
{
    public const EVENTS = [
        'passport_open' => 'H&S Passport: Đợt mới đã mở.',
        'passport_submitted' => 'H&S Passport: Có hoạt động cần rà soát.',
        'passport_confirmed' => 'H&S Passport: Hoạt động đã được xác nhận.',
        'passport_rejected' => 'H&S Passport: Hoạt động cần bổ sung.',
        'passport_feedback' => 'H&S Passport: Có phản hồi mới.',
        'passport_reminder' => 'H&S Passport: Kiểm tra nhiệm vụ trước hạn.',
        'announcement' => 'QuizNext: Có thông báo mới.',
        'support_resolved' => 'QuizNext: Phản hồi hỗ trợ đã được xử lý.',
    ];

    public function __construct(private AccessControl $access, private AuditWriter $audit) {}

    public function employee(int $employee, string $event, string $key): void
    {
        foreach (DB::table('users')->where('employee_id', $employee)->where('state', 'active')->pluck('id') as $user) {
            $this->user((int) $user, $event, $key);
        }
    }

    public function user(int $user, string $event, string $key): void
    {
        abort_unless(app()->environment('local', 'testing') && isset(self::EVENTS[$event]), 403);
        DB::transaction(function () use ($user, $event, $key): void {
            $account = DB::table('users')->where('id', $user)->where('state', 'active')->where('password_reset_required', false)->lockForUpdate()->first();
            if ($account === null) {
                return;
            }
            $eventKey = $event.':'.hash('sha256', $key);
            if (DB::table('notifications')->where('user_id', $user)->where('event_key', $eventKey)->exists()) {
                return;
            }
            $template = DB::table('notification_templates')->where('code', $event)->where('state', 'active')->orderByDesc('revision')->first();
            $now = now('UTC');
            $id = (int) DB::table('notifications')->insertGetId(['user_id' => $user, 'template_id' => $template?->id, 'event_key' => $eventKey, 'payload' => json_encode(['event' => $event, 'subject' => $template?->subject ?? self::EVENTS[$event], 'body' => $template?->body ?? 'Đăng nhập QuizNext để xem thông tin trong phạm vi được phép.'], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now]);
            // Only explicitly activated templates generate email delivery records.
            if ($template !== null) {
                DB::table('notification_deliveries')->insert(['notification_id' => $id, 'channel' => 'email', 'dedupe_key' => 'email:'.$id, 'state' => 'queued', 'attempt_count' => 0, 'created_at' => $now, 'updated_at' => $now]);
            }
        });
    }

    public function template(int $actor, array $input): void
    {
        abort_unless($this->access->global($actor, 'notification.manage'), 403);
        DB::transaction(function () use ($actor, $input): void {
            // Serialize template revision creation through a fixed, existing permission row.
            DB::table('permissions')->where('code', 'notification.manage')->lockForUpdate()->first();
            $latest = (int) DB::table('notification_templates')->where('code', $input['code'])->max('revision');
            if ($latest !== (int) $input['revision']) {
                throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi.']);
            }
            $now = now('UTC');
            if ($input['activate']) {
                DB::table('notification_templates')->where('code', $input['code'])->where('state', 'active')->update(['state' => 'retired', 'updated_at' => $now]);
            }
            $id = DB::table('notification_templates')->insertGetId(['code' => $input['code'], 'revision' => $latest + 1, 'subject' => $input['subject'], 'body' => $input['body'], 'state' => $input['activate'] ? 'active' : 'draft', 'created_at' => $now, 'updated_at' => $now]);
            $this->audit->record($actor, 'notification.template', 'notification_template', (string) $id);
        });
    }
}
