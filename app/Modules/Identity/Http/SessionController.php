<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Infrastructure\Persistence\Models\User;
use App\Modules\Organization\Contracts\EmployeeDirectory;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class SessionController
{
    public function login(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request, EmployeeDirectory $directory, AuditWriter $audit): RedirectResponse
    {
        $input = $request->validate(['login' => ['required', 'string', 'max:100'], 'password' => ['required', 'string', 'max:256']]);
        $login = Str::lower(trim($input['login']));
        $key = 'login:'.hash('sha256', $login.'|'.$request->ip());
        $ipKey = 'login-ip:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($ipKey, 40)) {
            throw ValidationException::withMessages(['login' => 'Vui lòng thử lại sau.']);
        }
        RateLimiter::hit($key, 60);
        RateLimiter::hit($ipKey, 60);
        $user = User::query()->where('login', $login)->first();
        $valid = $user instanceof User && is_string($user->password) && Hash::check($input['password'], $user->password);
        if (! $user instanceof User || ! $valid || $user->state !== 'active' || $user->password_reset_required || ($user->employee_id !== null && ! $directory->canAuthenticate((int) $user->employee_id))) {
            $audit->record(null, 'identity.login', 'user', null, 'denied', 'invalid_credentials');
            throw ValidationException::withMessages(['login' => 'Thông tin đăng nhập không hợp lệ.']);
        }
        if (Hash::needsRehash($user->password)) {
            $user->password = Hash::make($input['password']);
        }
        $user->last_login_at = now('UTC');
        $user->save();
        Auth::login($user, false);
        $request->session()->regenerate();
        $request->session()->put(['identity.version' => (int) $user->auth_version, 'identity.started' => time(), 'identity.last' => time()]);
        RateLimiter::clear($key);
        $audit->record((int) $user->id, 'identity.login', 'user', (string) $user->id);

        return redirect()->route('workspace');
    }

    public function destroy(Request $request, AuditWriter $audit): RedirectResponse
    {
        $id = Auth::id();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $audit->record($id === null ? null : (int) $id, 'identity.logout', 'user', $id === null ? null : (string) $id);

        return redirect()->route('login');
    }
}
