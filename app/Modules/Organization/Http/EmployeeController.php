<?php

namespace App\Modules\Organization\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EmployeeController
{
    private const FIELDS = ['id', 'code', 'full_name', 'org_unit_id', 'position_id', 'group_id', 'employment_status', 'location'];

    private function query(Request $request, AccessControl $access, string $permission): Builder
    {
        $ids = $access->employeeIds((int) $request->user()->getAuthIdentifier(), $permission);
        abort_if($ids === [], 403);
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:active,leave,inactive,resigned'], 'group' => ['nullable', 'integer'], 'sort' => ['nullable', 'in:code,full_name,employment_status'], 'direction' => ['nullable', 'in:asc,desc']]);
        $q = DB::table('employees');
        if ($ids !== null) {
            $q->whereIn('id', $ids);
        }
        if (! empty($input['search'])) {
            $search = $input['search'];
            $q->where(fn ($v) => $v->where('code', 'like', '%'.$search.'%')->orWhere('full_name', 'like', '%'.$search.'%'));
        }
        if (! empty($input['status'])) {
            $q->where('employment_status', $input['status']);
        }
        if (! empty($input['group'])) {
            $q->where('group_id', $input['group']);
        }

        return $q->orderBy($input['sort'] ?? 'code', $input['direction'] ?? 'asc')->orderBy('id');
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $manage = $access->global($actor, 'organization.manage');

        return Inertia::render('Admin/Employees', [
            'employees' => $this->query($request, $access, 'organization.read')->paginate(15, self::FIELDS)->withQueryString(),
            'filters' => $request->only(['search', 'status', 'group', 'sort', 'direction']),
            'units' => $manage ? DB::table('org_units')->where('state', 'active')->orderBy('name')->get(['id', 'name']) : [],
            'positions' => $manage ? DB::table('positions')->where('state', 'active')->orderBy('name')->get(['id', 'name']) : [],
            'groups' => $manage ? DB::table('employee_groups')->where('state', 'active')->orderBy('name')->get(['id', 'name']) : [],
            'canManage' => $manage,
            'canExport' => $access->global($actor, 'organization.export'),
        ]);
    }

    private function validated(Request $request, ?int $id): array
    {
        return $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('employees', 'code')->ignore($id)],
            'full_name' => ['required', 'string', 'max:255'],
            'org_unit_id' => ['nullable', 'integer', Rule::exists('org_units', 'id')->where('state', 'active')],
            'position_id' => ['nullable', 'integer', Rule::exists('positions', 'id')->where('state', 'active')],
            'group_id' => ['nullable', 'integer', Rule::exists('employee_groups', 'id')->where('state', 'active')],
            'employment_status' => ['required', 'in:active,leave,inactive,resigned'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);
    }

    public function store(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'organization.manage'), 403);
        $input = $this->validated($request, null);
        DB::transaction(function () use ($input, $actor, $audit): void {
            $id = DB::table('employees')->insertGetId([...$input, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $audit->record($actor, 'organization.employee_create', 'employee', (string) $id);
        });

        return redirect('/admin/employees')->with('status', 'Đã thêm nhân viên.');
    }

    public function update(Request $request, int $employee, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'organization.manage'), 403);
        $input = $this->validated($request, $employee);
        DB::transaction(function () use ($employee, $input, $actor, $audit): void {
            abort_unless(DB::table('employees')->where('id', $employee)->lockForUpdate()->first() !== null, 404);
            DB::table('employees')->where('id', $employee)->update([...$input, 'updated_at' => now('UTC')]);
            $audit->record($actor, 'organization.employee_update', 'employee', (string) $employee);
        });

        return redirect('/admin/employees')->with('status', 'Đã cập nhật nhân viên.');
    }

    public function export(Request $request, AccessControl $access, AuditWriter $audit): StreamedResponse
    {
        $q = $this->query($request, $access, 'organization.export')->select(self::FIELDS);
        $audit->record((int) $request->user()->getAuthIdentifier(), 'organization.employee_export', 'employee', null);
        $rows = $q->limit(10001)->get();
        abort_if($rows->count() > 10000, 422, 'Reduce export scope.');

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::FIELDS, ',', '"', '');
            foreach ($rows as $row) {
                $values = array_map(static function ($value): string {
                    $s = (string) $value;

                    return preg_match('/^[\s]*[=+\-@\t\r\n]/u', $s) ? "'".$s : $s;
                }, array_values((array) $row));
                fputcsv($out, $values, ',', '"', '');
            }
            fclose($out);
        }, 'quiznext-employees.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
