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
    public function handle(Request $request, Closure $next, EmployeeDirectory $directory, AccessControl $access): Response
    {
        $user = $request->user();
        $now = time();
        $started = $request->session()->get('identity.started');
        $last = $request->session()->get('identity.last');
        $version = $request->session()->get('identity.version');
        $idle = $user instanceof User && $access->global((int) $user->id, 'identity.manage') ? 1800 : 3600;
        if (! $user instanceof User || $user->state !== 'active' || $user->password_reset_required
            || $version !== (int) $user->auth_version || ! is_int($started) || ! is_int($last)
            || $now - $started >= 43200 || $now - $last >= $idle
            || ($user->employee_id !== null && ! $directory->canAuthenticate((int) $user->employee_id))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }
        $request->session()->put('identity.last', $now);
        $actor = (int) $user->id;
        Inertia::share('identity', [
            'login' => $user->login,
            'canRead' => $access->employeeIds($actor, 'organization.read') !== [],
            'canManage' => $access->global($actor, 'organization.manage'),
            'canIdentity' => $access->global($actor, 'identity.manage'),
            'canProfile' => $user->employee_id !== null && $access->employeeIds($actor, 'profile.read') !== [],
        ]);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
