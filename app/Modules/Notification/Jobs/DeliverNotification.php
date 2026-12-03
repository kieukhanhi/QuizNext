<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Organization\Contracts\EmployeeDirectory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class DeliverNotification implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        // No external SMTP, log mail, or production dispatch in this phase.
        abort_unless(app()->environment('local', 'testing'), 403);
        $row = DB::transaction(function () {
            $delivery = DB::table('notification_deliveries')->where('id', $this->deliveryId)->where('state', 'queued')->where('channel', 'email')->lockForUpdate()->first();
            if ($delivery === null) {
                return null;
            }
            DB::table('notification_deliveries')->where('id', $delivery->id)->update(['state' => 'sending', 'attempt_count' => (int) $delivery->attempt_count + 1, 'updated_at' => now('UTC')]);

            return DB::table('notifications as n')->join('users as u', 'u.id', '=', 'n.user_id')->where('n.id', $delivery->notification_id)->first(['n.payload', 'u.email', 'u.state', 'u.password_reset_required', 'u.employee_id']);
        });
        if ($row === null) {
            return;
        }
        $valid = $row->state === 'active' && ! $row->password_reset_required && filter_var($row->email, FILTER_VALIDATE_EMAIL) && ($row->employee_id === null || app(EmployeeDirectory::class)->canAuthenticate((int) $row->employee_id));
        if (! $valid) {
            DB::table('notification_deliveries')->where('id', $this->deliveryId)->update(['state' => 'failed', 'last_error_code' => 'recipient_unavailable', 'updated_at' => now('UTC')]);

            return;
        }
        try {
            $payload = json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR);
            Mail::mailer('array')->raw($payload['body'], fn ($m) => $m->to($row->email)->subject($payload['subject']));
            DB::table('notification_deliveries')->where('id', $this->deliveryId)->update(['state' => 'sent', 'sent_at' => now('UTC'), 'provider_ref' => 'local-array-simulation', 'updated_at' => now('UTC')]);
        } catch (Throwable) {
            DB::table('notification_deliveries')->where('id', $this->deliveryId)->update(['state' => 'unknown', 'last_error_code' => 'delivery_uncertain', 'updated_at' => now('UTC')]);
        }
    }
}
