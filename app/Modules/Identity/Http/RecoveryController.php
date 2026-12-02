<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class RecoveryController
{
    public function requestForm(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function send(Request $request, AuditWriter $audit): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $email = Str::lower(trim($input['email']));
        $key = 'reset:'.hash('sha256', $email);
        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 900);
            $token = bin2hex(random_bytes(32));
            $sent = DB::transaction(function () use ($email, $token, $audit): bool {
                $user = User::query()->where('email', $email)->whereNotNull('email_verified_at')
                    ->whereIn('state', ['pending', 'active'])->lockForUpdate()->first();
                if (! $user instanceof User) {
                    return false;
                }
                DB::table('password_reset_tokens')->updateOrInsert(['email' => $email], ['token' => hash('sha256', $token), 'created_at' => now('UTC')]);
                $audit->record(null, 'identity.recovery_requested', 'user', (string) $user->id);

                return true;
            });
            if ($sent) {
                // Use configured origin; never trust the incoming Host header for reset links.
                $url = rtrim((string) config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $email], false);
                try {
                    Mail::raw('Liên kết đặt mật khẩu QuizNext (30 phút): '.$url, fn ($m) => $m->to($email)->subject('QuizNext - Đặt mật khẩu'));
                } catch (Throwable) {
                    $audit->record(null, 'identity.recovery_delivery', 'user', null, 'failed', 'mail_failure');
                }
            }
        }

        return redirect()->route('password.request')->with('status', 'Nếu địa chỉ hợp lệ, hướng dẫn đặt mật khẩu sẽ được gửi.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function reset(Request $request, AuditWriter $audit): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'password' => ['required', 'string', 'min:15', 'max:128', 'confirmed', 'not_in:passwordpassword,123456789012345,1234567890123456,qwertyuiopasdfgh'],
        ]);
        $email = Str::lower(trim($input['email']));
        DB::transaction(function () use ($email, $input, $audit): void {
            $user = User::query()->where('email', $email)->whereNotNull('email_verified_at')->whereIn('state', ['pending', 'active'])->lockForUpdate()->first();
            $row = DB::table('password_reset_tokens')->where('email', $email)->lockForUpdate()->first();
            if (! $user instanceof User || $row === null || $row->created_at < now('UTC')->subMinutes(30)->format('Y-m-d H:i:s') || ! hash_equals((string) $row->token, hash('sha256', $input['token']))) {
                throw ValidationException::withMessages(['email' => 'Liên kết không hợp lệ hoặc đã hết hạn.']);
            }
            $user->forceFill(['password' => Hash::make($input['password']), 'password_reset_required' => false, 'state' => 'active', 'auth_version' => (int) $user->auth_version + 1])->save();
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            $audit->record((int) $user->id, 'identity.password_reset', 'user', (string) $user->id);
        });

        return redirect()->route('login')->with('status', 'Đã đặt mật khẩu. Vui lòng đăng nhập lại.');
    }
}
