<?php

namespace App\Modules\Evaluation\Http;

use App\Modules\Evaluation\Application\CycleService;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Organization\Contracts\EmployeeDirectory;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class EvaluationController
{
    private function actor(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }

    private function manage(Request $request, AccessControl $access): void
    {
        abort_unless($access->global($this->actor($request), 'evaluation.manage'), 403);
    }

    private function scope(Request $request, AccessControl $access): ?array
    {
        $ids = $access->employeeIds($this->actor($request), 'evaluation.read');
        abort_if($ids === [], 403);

        return $ids;
    }

    private function cycles(?array $ids): Builder
    {
        $query = DB::table('evaluation_cycles');
        if ($ids !== null) {
            $query->where('state', '<>', 'draft')->whereExists(fn ($q) => $q->selectRaw('1')->from('evaluation_participants as p')->whereColumn('p.cycle_id', 'evaluation_cycles.id')->whereIn('p.employee_id', $ids));
        }

        return $query;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $ids = $this->scope($request, $access);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:draft,scheduled,active,reviewing,completed,archived']]);
        $query = $this->cycles($ids);
        if (! empty($filters['search'])) {
            $query->where(fn ($q) => $q->where('code', 'like', '%'.$filters['search'].'%')->orWhere('name', 'like', '%'.$filters['search'].'%'));
        }
        if (! empty($filters['state'])) {
            $query->where('state', $filters['state']);
        }

        return Inertia::render('Evaluation/Index', ['cycles' => $query->orderByDesc('id')->paginate(15)->withQueryString(), 'filters' => $filters, 'canManage' => $access->global($this->actor($request), 'evaluation.manage')]);
    }

    public function show(Request $request, int $cycle, AccessControl $access, EmployeeDirectory $directory): Response
    {
        $ids = $this->scope($request, $access);
        $row = $this->cycles($ids)->where('id', $cycle)->first();
        abort_if($row === null, 404);
        $manage = $access->global($this->actor($request), 'evaluation.manage');
        $version = DB::table('cycle_versions')->where('cycle_id', $cycle)->orderByDesc('revision')->first();
        abort_if($version === null, 409);
        $participants = DB::table('evaluation_participants')->where('cycle_id', $cycle);
        if ($ids !== null) {
            $participants->whereIn('employee_id', $ids);
        }
        $counts = (clone $participants)->selectRaw('eligibility_state, count(*) as total')->groupBy('eligibility_state')->pluck('total', 'eligibility_state');
        $page = $participants->orderBy('id')->paginate(25)->withQueryString();
        $page->through(function ($p) use ($manage): array {
            $snapshot = json_decode((string) $p->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);

            return ['id' => (int) $p->id, 'employee_id' => (int) $p->employee_id, 'code' => $snapshot['code'], 'full_name' => $snapshot['full_name'], 'eligibility_state' => $p->eligibility_state, 'eligibility_reason' => $manage ? $p->eligibility_reason : null, 'component_exemptions' => $manage ? ($snapshot['component_exemptions'] ?? []) : array_fill_keys(array_keys($snapshot['component_exemptions'] ?? []), 'Miễn')];
        });
        $filters = $request->validate(['candidate' => ['nullable', 'string', 'max:100']]);
        $search = $filters['candidate'] ?? '';

        return Inertia::render('Evaluation/Show', [
            'cycle' => $row, 'revision' => (int) $version->revision, 'config' => json_decode((string) $version->config, true, 512, JSON_THROW_ON_ERROR),
            'versions' => $manage ? DB::table('cycle_versions')->where('cycle_id', $cycle)->orderByDesc('revision')->get(['revision', 'state', 'published_at', 'created_at']) : [],
            'participants' => $page, 'counts' => $counts, 'canManage' => $manage,
            'candidates' => $manage && $row->state === 'draft' ? $directory->evaluationCandidates($search) : [],
            'candidateSearch' => $search,
        ]);
    }

    private function input(Request $request, ?int $cycle = null, bool $copy = false): array
    {
        $rules = ['code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('evaluation_cycles', 'code')->ignore($cycle)], 'name' => ['required', 'string', 'max:255'], 'starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at']];
        if (! $copy) {
            $rules['components'] = ['required', 'array:knowledge,attitude,performance', 'min:1'];
            $rules['components.*'] = ['required', 'array:starts_at,ends_at'];
            $rules['components.*.starts_at'] = ['required', 'date_format:Y-m-d\TH:i'];
            $rules['components.*.ends_at'] = ['required', 'date_format:Y-m-d\TH:i'];
        }
        if ($cycle !== null) {
            $rules['revision'] = ['required', 'integer', 'min:1'];
        }

        return $request->validate($rules);
    }

    public function store(Request $request, AccessControl $access, CycleService $service): RedirectResponse
    {
        $this->manage($request, $access);
        $id = $service->create($this->actor($request), $this->input($request));

        return redirect('/evaluations/'.$id)->with('status', 'Đã tạo kỳ nháp.');
    }

    public function update(Request $request, int $cycle, AccessControl $access, CycleService $service): RedirectResponse
    {
        $this->manage($request, $access);
        $service->update($this->actor($request), $cycle, $this->input($request, $cycle));

        return redirect('/evaluations/'.$cycle)->with('status', 'Đã tạo phiên bản cấu hình mới.');
    }

    public function copy(Request $request, int $cycle, AccessControl $access, CycleService $service): RedirectResponse
    {
        $this->manage($request, $access);
        $id = $service->copy($this->actor($request), $cycle, $this->input($request, copy: true));

        return redirect('/evaluations/'.$id)->with('status', 'Đã sao chép cấu hình nháp; chưa có người tham gia.');
    }

    public function enroll(Request $request, int $cycle, AccessControl $access, CycleService $service): RedirectResponse
    {
        $this->manage($request, $access);
        $input = $request->validate(['employee_ids' => ['required', 'array', 'min:1', 'max:100'], 'employee_ids.*' => ['required', 'integer', 'distinct', 'min:1']]);
        $service->enroll($this->actor($request), $cycle, array_map('intval', $input['employee_ids']));

        return redirect('/evaluations/'.$cycle)->with('status', 'Đã thêm người tham gia.');
    }

    public function eligibility(Request $request, int $cycle, int $participant, AccessControl $access, CycleService $service): RedirectResponse
    {
        $this->manage($request, $access);
        $input = $request->validate(['eligibility_state' => ['required', 'in:pending,eligible,exempt,ineligible,unknown'], 'eligibility_reason' => ['nullable', 'required_if:eligibility_state,exempt,ineligible,unknown', 'string', 'max:255'], 'component_exemptions' => ['nullable', 'array:knowledge,attitude,performance'], 'component_exemptions.*' => ['nullable', 'string', 'max:255']]);
        $service->eligibility($this->actor($request), $cycle, $participant, $input);

        return redirect('/evaluations/'.$cycle)->with('status', 'Đã cập nhật điều kiện tham gia.');
    }

    public function remove(Request $request, int $cycle, int $participant, AccessControl $access, CycleService $service): RedirectResponse
    {
        $this->manage($request, $access);
        $service->remove($this->actor($request), $cycle, $participant);

        return redirect('/evaluations/'.$cycle)->with('status', 'Đã bỏ người tham gia khỏi kỳ nháp.');
    }

    public function transition(Request $request, int $cycle, AccessControl $access, CycleService $service): RedirectResponse
    {
        $this->manage($request, $access);
        $input = $request->validate(['state' => ['required', 'in:scheduled,active,reviewing,completed,archived'], 'confirmed' => ['accepted']]);
        $service->transition($this->actor($request), $cycle, $input['state']);

        return redirect('/evaluations/'.$cycle)->with('status', 'Đã chuyển trạng thái kỳ.');
    }
}
