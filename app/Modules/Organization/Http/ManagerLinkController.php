<?php

namespace App\Modules\Organization\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ManagerLinkController
{
    private function authorizeRequest(Request $request, AccessControl $access): int
    {
        $id = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($id, 'organization.manage'), 403);

        return $id;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $this->authorizeRequest($request, $access);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'relation_type' => ['nullable', 'in:team_leader,sales_supervisor,regional_manager'],
        ]);
        $query = DB::table('employee_manager_links as l')
            ->join('employees as e', 'e.id', '=', 'l.employee_id')
            ->join('employees as m', 'm.id', '=', 'l.manager_id')
            ->whereNull('l.valid_until');
        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('e.code', 'like', $search)
                ->orWhere('e.full_name', 'like', $search)
                ->orWhere('m.code', 'like', $search)
                ->orWhere('m.full_name', 'like', $search));
        }
        if (! empty($filters['relation_type'])) {
            $query->where('l.relation_type', $filters['relation_type']);
        }

        return Inertia::render('Admin/ManagerLinks', [
            'employees' => DB::table('employees')->orderBy('code')->limit(1000)->get(['id', 'code', 'full_name']),
            'links' => $query->orderBy('l.id')->paginate(25, [
                'l.id', 'e.code as employee_code', 'e.full_name as employee_name',
                'm.code as manager_code', 'm.full_name as manager_name',
                'l.relation_type', 'l.valid_from',
            ])->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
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
