<?php

namespace App\Modules\Organization\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class CatalogController
{
    private const TABLES = ['units' => 'org_units', 'positions' => 'positions', 'groups' => 'employee_groups'];

    private function authorizeRequest(Request $request, AccessControl $access): int
    {
        $id = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($id, 'organization.manage'), 403);

        return $id;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $this->authorizeRequest($request, $access);

        return Inertia::render('Admin/Catalogs', [
            'units' => DB::table('org_units')->orderBy('code')->get(['id', 'code', 'name', 'state', 'parent_id']),
            'positions' => DB::table('positions')->orderBy('code')->get(['id', 'code', 'name', 'state']),
            'groups' => DB::table('employee_groups')->orderBy('code')->get(['id', 'code', 'name', 'state', 'level']),
        ]);
    }

    public function managerIndex(Request $request, AccessControl $access): Response
    {
        $this->authorizeRequest($request, $access);

        return Inertia::render('Admin/ManagerLinks', [
            'employees' => DB::table('employees')->orderBy('code')->limit(1000)->get(['id', 'code', 'full_name']),
            'links' => DB::table('employee_manager_links as l')
                ->join('employees as e', 'e.id', '=', 'l.employee_id')
                ->join('employees as m', 'm.id', '=', 'l.manager_id')
                ->whereNull('l.valid_until')->orderBy('l.id')
                ->paginate(25, ['l.id', 'e.full_name as employee_name', 'm.full_name as manager_name', 'l.relation_type', 'l.valid_from']),
        ]);
    }

    public function save(Request $request, string $kind, AccessControl $access, AuditWriter $audit, ?int $id = null): RedirectResponse
    {
        $actor = $this->authorizeRequest($request, $access);
        abort_unless(isset(self::TABLES[$kind]), 404);
        $table = self::TABLES[$kind];
        $rules = ['code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique($table, 'code')->ignore($id)], 'name' => ['required', 'string', 'max:255'], 'state' => ['required', 'in:active,inactive']];
        if ($kind === 'units') {
            $rules['parent_id'] = ['nullable', 'integer', 'exists:org_units,id'];
        }
        if ($kind === 'groups') {
            $rules['level'] = ['nullable', 'integer', 'min:0', 'max:1000'];
        }
        $input = $request->validate($rules);
        DB::transaction(function () use ($table, $kind, $id, $input, $actor, $audit): void {
            if ($kind === 'units') {
                $units = DB::table('org_units')->orderBy('id')->lockForUpdate()->get(['id', 'parent_id'])->keyBy('id');
                $parent = $input['parent_id'] ?? null;
                $seen = [];
                while ($parent !== null) {
                    $parent = (int) $parent;
                    if ($parent === $id || isset($seen[$parent])) {
                        throw ValidationException::withMessages(['parent_id' => 'Cơ cấu đơn vị không được tạo vòng lặp.']);
                    }
                    $seen[$parent] = true;
                    $parent = $units->get($parent)?->parent_id;
                }
            }
            if ($id === null) {
                $key = DB::table($table)->insertGetId([...$input, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            } else {
                abort_unless(DB::table($table)->where('id', $id)->lockForUpdate()->first() !== null, 404);
                DB::table($table)->where('id', $id)->update([...$input, 'updated_at' => now('UTC')]);
                $key = $id;
            }
            $audit->record($actor, 'organization.catalog_save', $table, (string) $key);
        });

        return redirect('/admin/catalogs')->with('status', 'Đã lưu danh mục.');
    }

    public function manager(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->authorizeRequest($request, $access);
        $input = $request->validate(['employee_id' => ['required', 'integer', 'exists:employees,id'], 'manager_id' => ['required', 'integer', 'different:employee_id', 'exists:employees,id'], 'relation_type' => ['required', 'in:team_leader,sales_supervisor,regional_manager']]);
        DB::transaction(function () use ($input, $actor, $audit): void {
            // Serializes graph edits across all relation types in this initial implementation.
            DB::table('employees')->orderBy('id')->lockForUpdate()->get(['id']);
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $links = DB::table('employee_manager_links')->where('valid_from', '<=', $now)->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))->get();
            $front = [(int) $input['manager_id']];
            $seen = [];
            while ($front !== []) {
                $next = [];
                foreach ($front as $id) {
                    if ($id === (int) $input['employee_id']) {
                        throw ValidationException::withMessages(['manager_id' => 'Quan hệ quản lý tạo vòng lặp.']);
                    }
                    if (isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    foreach ($links->where('employee_id', $id) as $link) {
                        $next[] = (int) $link->manager_id;
                    }
                }
                $front = $next;
            }
            DB::table('employee_manager_links')->where('employee_id', $input['employee_id'])->where('relation_type', $input['relation_type'])->whereNull('valid_until')->update(['valid_until' => $now, 'updated_at' => $now]);
            $id = DB::table('employee_manager_links')->insertGetId([...$input, 'valid_from' => $now, 'valid_until' => null, 'source_quality' => 'verified', 'created_at' => $now, 'updated_at' => $now]);
            $audit->record($actor, 'organization.manager_assign', 'manager_link', (string) $id);
        });

        return redirect('/admin/manager-links')->with('status', 'Đã cập nhật tuyến quản lý.');
    }
}
