<?php

namespace App\Modules\Reporting\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Reporting\Application\ReportColumns;
use App\Modules\Reporting\Application\ReportExport;
use App\Modules\Reporting\Application\ReportReader;
use App\Modules\Reporting\Application\ReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class ReportController
{
    private function actor(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }

    private function filters(Request $request, bool $export = false): array
    {
        return $request->validate(['cycle_id' => [$export ? 'required' : 'nullable', 'integer', 'min:1'], 'other_cycle_id' => ['nullable', 'integer', 'min:1', 'different:cycle_id'], 'employee_id' => ['nullable', 'integer', 'min:1'], 'group_id' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'string', 'max:64']]);
    }

    public function index(Request $request, ReportScope $scope, ReportReader $reader, string $type = 'overview'): Response
    {
        $actor = $this->actor($request);
        $types = $scope->types($actor);
        abort_if($types === [], 403);
        $filters = $this->filters($request);
        $cards = [];
        if ($type === 'overview') {
            foreach (array_diff($types, ['comparison']) as $report) {
                $cycles = $reader->cycles($actor, $report);
                $cycle = $cycles[0] ?? null;
                $data = $cycle === null ? [] : DB::transaction(fn () => $reader->read($actor, $report, ['cycle_id' => $cycle['id']]));
                $cards[] = ['type' => $report, 'cycle' => $cycle, 'summary' => $reader->summary($data)];
            }

            return Inertia::render('Reporting/Index', ['type' => $type, 'types' => $types, 'cards' => $cards, 'scopeLabel' => $this->scopeLabel($request), 'filters' => $filters, 'cycles' => [], 'columns' => [], 'rows' => null, 'summary' => null, 'snapshot' => null, 'canExport' => false, 'exports' => []]);
        }
        abort_unless(in_array($type, $types, true), 403);
        $cycles = $reader->cycles($actor, $type);
        $filters['cycle_id'] = $filters['cycle_id'] ?? ($cycles[0]['id'] ?? null);
        $data = DB::transaction(fn () => $reader->read($actor, $type, $filters));
        $page = max(1, min((int) $request->query('page', 1), max(1, (int) ceil(count($data) / 25))));
        $rows = new LengthAwarePaginator(array_slice($data, ($page - 1) * 25, 25), count($data), 25, $page, ['path' => $request->url(), 'query' => $request->query()]);
        $exports = DB::table('report_exports')->where('requested_by', $actor)->where('report_type', $type)->where('state', 'ready')->where('expires_at', '>', now('UTC'))->orderByDesc('id')->limit(10)->get(['id', 'created_at', 'expires_at']);

        return Inertia::render('Reporting/Index', ['type' => $type, 'types' => $types, 'cards' => [], 'scopeLabel' => $this->scopeLabel($request, $scope), 'filters' => $filters, 'cycles' => $cycles, 'columns' => ReportColumns::for($type), 'rows' => $rows, 'summary' => $reader->summary($data), 'snapshot' => ReportColumns::hash($data), 'canExport' => $scope->ids($actor, $type, true) !== [] && ! empty($filters['cycle_id']) && ($type !== 'comparison' || ! empty($filters['other_cycle_id'])), 'exports' => $exports]);
    }

    private function scopeLabel(Request $request): string
    {
        $actor = $this->actor($request);
        $ids = app(AccessControl::class)->employeeIds($actor, 'reporting.read');
        if ($ids === null) {
            return 'Quản trị / HR — toàn tổ chức theo quyền từng báo cáo';
        }
        if ($ids === [(int) $request->user()->employee_id]) {
            return 'Nhân viên — dữ liệu cá nhân';
        }

        return 'Quản lý — phạm vi được cấp';
    }

    public function export(Request $request, string $type, ReportExport $export): RedirectResponse
    {
        $filters = $this->filters($request, true);
        $input = $request->validate(['snapshot' => ['required', 'regex:/^[a-f0-9]{64}$/D']]);
        $export->create($this->actor($request), $type, $filters, $input['snapshot']);

        return redirect('/reports/'.$type.'?'.http_build_query($filters))->with('status', 'Đã tạo Excel. Tải file trong danh sách xuất báo cáo.');
    }

    public function download(Request $request, int $export, ReportExport $service): HttpResponse
    {
        return $service->download($this->actor($request), $export);
    }
}
