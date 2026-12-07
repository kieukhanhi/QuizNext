<?php

namespace App\Modules\Performance\Http;

use App\Modules\Evaluation\Contracts\AssessmentEligibility;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Performance\Application\PerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PerformanceController
{
    private function actor(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }

    private function manage(Request $request, AccessControl $access): int
    {
        $actor = $this->actor($request);
        abort_unless($access->global($actor, 'performance.manage'), 403);

        return $actor;
    }

    private function rules(): array
    {
        return ['score' => ['required', 'regex:/^(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,6})?$/D', 'numeric', 'min:0', 'max:999999.999999'], 'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:1000']];
    }

    public function index(Request $request, AccessControl $access, AssessmentEligibility $eligibility): Response
    {
        $actor = $this->actor($request);
        $scope = $access->employeeIds($actor, 'performance.read');
        abort_if($scope === [], 403);
        $manage = $access->global($actor, 'performance.manage');
        $input = $request->validate(['cycle_id' => ['nullable', 'integer', 'min:1']]);
        $cycle = isset($input['cycle_id']) ? (int) $input['cycle_id'] : null;
        $q = DB::table('performance_results as r')->join('evaluation_participants as p', 'p.id', '=', 'r.participant_id')->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id');
        if ($scope !== null) {
            $q->whereIn('p.employee_id', $scope);
        }
        if ($cycle !== null) {
            $q->where('p.cycle_id', $cycle);
        }
        if (! $manage) {
            $q->where('r.state', 'approved');
        }
        $results = $q->orderByDesc('r.id')->paginate(25, ['r.id', 'r.participant_id', 'r.revision', 'r.score', 'r.state', 'r.source_kind', 'r.reason', 'r.recorded_by', 'r.recorded_at', 'p.scope_snapshot', 'p.cycle_id', 'c.name as cycle_name'])->withQueryString()->through(function ($row) use ($manage): array {
            $s = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);

            return ['id' => (int) $row->id, 'participant_id' => (int) $row->participant_id, 'revision' => (int) $row->revision, 'score' => (string) $row->score, 'state' => $row->state, 'source_kind' => $manage ? $row->source_kind : null, 'reason' => $manage ? $row->reason : null, 'recorded_by' => $manage ? $row->recorded_by : null, 'recorded_at' => $row->recorded_at, 'code' => $s['code'], 'full_name' => $s['full_name'], 'cycle_id' => (int) $row->cycle_id, 'cycle_name' => $row->cycle_name];
        });
        $candidates = $manage ? $eligibility->candidates('performance', null, $cycle) : [];
        $versions = DB::table('performance_results')->whereIn('participant_id', array_column($candidates, 'id'))->groupBy('participant_id')->selectRaw('participant_id, max(revision) as revision')->pluck('revision', 'participant_id');
        $candidates = array_map(fn ($p) => [...$p, 'revision' => (int) $versions->get($p['id'], 0)], $candidates);

        return Inertia::render('Performance/Index', ['results' => $results, 'canManage' => $manage, 'candidates' => $candidates, 'cycleId' => $cycle]);
    }

    public function record(Request $request, AccessControl $access, PerformanceService $service): RedirectResponse
    {
        $actor = $this->manage($request, $access);
        $input = $request->validate([...$this->rules(), 'participant_id' => ['required', 'integer', 'min:1']]);
        $service->record($actor, (int) $input['participant_id'], $input);

        return redirect('/performance')->with('status', 'Đã lưu phiên bản điểm nháp.');
    }

    public function approve(Request $request, int $result, AccessControl $access, PerformanceService $service): RedirectResponse
    {
        $actor = $this->manage($request, $access);
        $request->validate(['confirmed' => ['accepted']]);
        $service->approve($actor, $result);

        return redirect('/performance')->with('status', 'Đã xác nhận điểm kinh doanh.');
    }

    /** @return array<string, array> */
    private function parseCsv(string $csv): array
    {
        $stream = fopen('php://temp', 'w+');
        abort_if($stream === false, 500);
        fwrite($stream, $csv);
        rewind($stream);
        $rows = [];
        try {
            if (fgetcsv($stream, 0, ',', '"', '') !== ['employee_code', 'score', 'revision', 'reason']) {
                throw ValidationException::withMessages(['csv' => 'Header CSV không đúng mẫu.']);
            }
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if (count($row) !== 4 || count($rows) >= 100 || ! mb_check_encoding(implode('', $row), 'UTF-8')) {
                    throw ValidationException::withMessages(['csv' => 'Dòng CSV không hợp lệ hoặc quá 100 dòng.']);
                }
                $code = trim((string) $row[0]);
                if ($code === '' || strlen($code) > 100 || isset($rows[$code])) {
                    throw ValidationException::withMessages(['csv' => 'Mã nhân viên trống hoặc trùng.']);
                }
                $rows[$code] = Validator::make(['score' => trim((string) $row[1]), 'revision' => trim((string) $row[2]), 'reason' => trim((string) $row[3])], $this->rules())->validate();
            }
        } finally {
            fclose($stream);
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['csv' => 'Không có dữ liệu.']);
        }

        return $rows;
    }

    public function preview(Request $request, AccessControl $access, PerformanceService $service, AssessmentEligibility $eligibility): JsonResponse
    {
        $actor = $this->manage($request, $access);
        $input = $request->validate(['cycle_id' => ['required', 'integer', 'min:1'], 'csv' => ['required', 'string', 'max:200000']]);
        $rows = $this->parseCsv($input['csv']);
        $preview = DB::transaction(function () use ($rows, $input, $actor, $service, $eligibility): array {
            $seen = [];
            $result = [];
            foreach ($rows as $code => $row) {
                $participant = $eligibility->resolveParticipant((int) $input['cycle_id'], (string) $code);
                if (isset($seen[$participant])) {
                    throw ValidationException::withMessages(['csv' => 'Trùng người tham gia trong kỳ.']);
                }
                $seen[$participant] = true;
                $service->validateRecord($actor, $participant, $row);
                $result[] = ['employee_code' => (string) $code, 'score' => (string) $row['score'], 'revision' => (int) $row['revision'] + 1];
            }

            return $result;
        });

        return response()->json(['rows' => $preview, 'digest' => hash('sha256', $input['cycle_id']."\n".$input['csv'])]);
    }

    public function import(Request $request, AccessControl $access, PerformanceService $service, AssessmentEligibility $eligibility): RedirectResponse
    {
        $actor = $this->manage($request, $access);
        $input = $request->validate(['cycle_id' => ['required', 'integer', 'min:1'], 'csv' => ['required', 'string', 'max:200000'], 'confirmed' => ['accepted'], 'digest' => ['required', 'regex:/^[a-f0-9]{64}$/D']]);
        if (! hash_equals(hash('sha256', $input['cycle_id']."\n".$input['csv']), $input['digest'])) {
            throw ValidationException::withMessages(['csv' => 'Dữ liệu đã thay đổi, hãy kiểm tra lại trước khi nhập.']);
        }
        $rows = $this->parseCsv($input['csv']);
        DB::transaction(function () use ($rows, $input, $actor, $service, $eligibility): void {
            $seen = [];
            foreach ($rows as $code => $row) {
                $participant = $eligibility->resolveParticipant((int) $input['cycle_id'], (string) $code);
                if (isset($seen[$participant])) {
                    throw ValidationException::withMessages(['csv' => 'Trùng người tham gia trong kỳ.']);
                }
                $seen[$participant] = true;
                $service->record($actor, $participant, $row, 'csv');
            }
        });

        return redirect('/performance')->with('status', 'Đã nhập '.count($rows).' điểm nháp; cần xác nhận.');
    }
}
