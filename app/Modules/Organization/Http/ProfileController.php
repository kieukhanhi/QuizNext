<?php

namespace App\Modules\Organization\Http;

use App\Modules\Identity\Contracts\AccessControl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class ProfileController
{
    public function show(Request $request, AccessControl $access): Response
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $employee = $request->user()->employee_id;
        $ids = $access->employeeIds($actor, 'profile.read');
        abort_unless($employee !== null && ($ids === null || in_array((int) $employee, $ids, true)), 403);

        return Inertia::render('Employee/Profile', ['profile' => DB::table('employees')->where('id', $employee)->first(['code', 'full_name', 'employment_status', 'location', 'email', 'phone'])]);
    }
}
