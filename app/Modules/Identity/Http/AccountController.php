<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\GrantService;
use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AccountController
{
    private function authorizeRequest(Request $request, AccessControl $access, bool $confirm = false): int
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'identity.manage'), 403);
        if ($confirm) {
            $input = $request->validate(['current_password' => ['required', 'string', 'max:256']]);
            if (! Hash::check($input['current_password'], (string) $request->user()->getAuthPassword())) {
                throw ValidationException::withMessages(['current_password' => 'Xác thực lại không thành công.']);
            }
        }

        return $actor;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $this->authorizeRequest($request, $access);

        return Inertia::render('Admin/Accounts', [
            'accounts' => DB::table('users')->orderBy('id')->paginate(25, ['id', 'login', 'employee_id', 'email', 'state', 'password_reset_required']),
            'roles' => DB::table('roles')->where('state', 'active')->orderBy('code')->get(['id', 'code', 'name']),
            'grants' => DB::table('user_role_grants as g')->join('roles as r', 'r.id', '=', 'g.role_id')->whereNull('g.revoked_at')->orderBy('g.id')->paginate(25, ['g.id', 'g.user_id', 'r.code as role', 'g.scope_key'], 'grants_page'),
        ]);
    }

    public function store(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->authorizeRequest($request, $access, true);
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $input = $request->validate([
            'login' => ['required', 'regex:/^[a-z0-9._-]{3,100}$/D', Rule::unique('users', 'login')],
            'employee_id' => ['required', 'integer', 'exists:employees,id', Rule::unique('users', 'employee_id')],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'verified' => ['accepted'],
        ]);
        DB::transaction(function () use ($input, $actor, $audit): void {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);
            abort_unless(app(AccessControl::class)->global($actor, 'identity.manage'), 403);
            $now = now('UTC');
            $id = DB::table('users')->insertGetId(['login' => $input['login'], 'employee_id' => $input['employee_id'], 'email' => strtolower($input['email']), 'email_verified_at' => $now, 'password' => null, 'state' => 'pending', 'password_reset_required' => true, 'auth_version' => 1, 'last_login_at' => null, 'created_at' => $now, 'updated_at' => $now]);
            $audit->record($actor, 'identity.provision', 'user', (string) $id);
        });

        return redirect('/admin/accounts')->with('status', 'Đã tạo tài khoản chờ đặt mật khẩu. Chưa cấp quyền.');
    }

    public function grant(Request $request, AccessControl $access, GrantService $grants): RedirectResponse
    {
        $actor = $this->authorizeRequest($request, $access, true);
        $input = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'role' => ['required', 'string', 'max:64'], 'scope' => ['required', 'in:self,supervised,organization'], 'org_unit_id' => ['nullable', 'integer', 'exists:org_units,id']]);
        $grants->grant($actor, (int) $input['user_id'], $input['role'], $input['scope'], isset($input['org_unit_id']) ? (int) $input['org_unit_id'] : null);

        return redirect('/admin/accounts')->with('status', 'Đã cấp quyền.');
    }

    public function revoke(Request $request, int $grant, AccessControl $access, GrantService $grants): RedirectResponse
    {
        $actor = $this->authorizeRequest($request, $access, true);
        $grants->revoke($actor, $grant);

        return redirect('/admin/accounts')->with('status', 'Đã thu hồi quyền.');
    }

    public function disable(Request $request, int $user, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->authorizeRequest($request, $access, true);
        abort_if($actor === $user, 403);
        DB::transaction(function () use ($actor, $user, $audit): void {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);
            abort_unless(app(AccessControl::class)->global($actor, 'identity.manage'), 403);
            $target = DB::table('users')->where('id', $user)->first();
            abort_if($target === null, 404);
            DB::table('users')->where('id', $user)->update(['state' => 'disabled', 'auth_version' => (int) $target->auth_version + 1, 'updated_at' => now('UTC')]);
            if ($target->email !== null) {
                DB::table('password_reset_tokens')->where('email', $target->email)->delete();
            }
            $audit->record($actor, 'identity.disable', 'user', (string) $user);
        });

        return redirect('/admin/accounts')->with('status', 'Đã khóa tài khoản.');
    }

    public function enable(Request $request, int $user, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->authorizeRequest($request, $access, true);
        abort_if($actor === $user, 403);
        DB::transaction(function () use ($actor, $user, $audit): void {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);
            abort_unless(app(AccessControl::class)->global($actor, 'identity.manage'), 403);
            $target = DB::table('users')->where('id', $user)->first();
            abort_if($target === null, 404);
            if ($target->state !== 'disabled' || $target->email === null || $target->email_verified_at === null) {
                throw ValidationException::withMessages(['current_password' => 'Chỉ mở khóa tài khoản đã xác minh email và đang bị khóa.']);
            }
            DB::table('users')->where('id', $user)->update(['state' => 'pending', 'password' => null, 'password_reset_required' => true, 'auth_version' => (int) $target->auth_version + 1, 'updated_at' => now('UTC')]);
            DB::table('password_reset_tokens')->where('email', $target->email)->delete();
            $audit->record($actor, 'identity.enable_pending', 'user', (string) $user);
        });

        return redirect('/admin/accounts')->with('status', 'Tài khoản đã chuyển sang chờ đặt mật khẩu mới.');
    }
}
