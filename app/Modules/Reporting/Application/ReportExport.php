<?php

namespace App\Modules\Reporting\Application;

use App\Modules\Reporting\Infrastructure\XlsxWriter;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ReportExport
{
    private const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(private ReportReader $reader, private ReportScope $scope, private XlsxWriter $writer, private AuditWriter $audit) {}

    public function create(int $actor, string $type, array $filters, string $expected): int
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $rows = DB::transaction(fn () => $this->reader->read($actor, $type, $filters, true));
        if (! hash_equals($expected, ReportColumns::hash($rows))) {
            throw ValidationException::withMessages(['snapshot' => 'Dữ liệu hoặc phạm vi xuất đã thay đổi. Hãy tải lại báo cáo trước khi xuất.']);
        }
        $disk = Storage::disk('report_exports');
        $key = 'reports/'.Str::uuid().'.xlsx';
        $disk->makeDirectory('reports');
        $path = $disk->path($key);
        $now = now('UTC');
        try {
            $this->writer->write($path, ReportColumns::for($type), $rows, ['Loại báo cáo' => $type, 'Kỳ / đợt ID' => $filters['cycle_id'] ?? '', 'Kỳ đối chiếu ID' => $filters['other_cycle_id'] ?? '', 'Bộ lọc' => json_encode($filters, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'Thời điểm UTC' => $now->toIso8601String(), 'Số dòng' => count($rows), 'Snapshot SHA256' => $expected, 'Ghi chú' => 'Chỉ kết quả đã công bố / duyệt; điểm thập phân được lưu dạng văn bản để giữ nguyên độ chính xác.']);
            $bytes = $disk->get($key);
            abort_unless(is_string($bytes), 500);
            $id = DB::transaction(function () use ($actor, $type, $filters, $expected, $rows, $key, $bytes, $now): int {
                $file = DB::table('stored_files')->insertGetId(['storage_key' => $key, 'original_name' => 'quiznext-'.$type.'.xlsx', 'mime_type' => self::MIME, 'byte_size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'state' => 'ready', 'uploaded_by' => $actor, 'created_at' => $now, 'updated_at' => $now]);
                $id = (int) DB::table('report_exports')->insertGetId(['requested_by' => $actor, 'cycle_id' => $type === 'passport' ? null : ($filters['cycle_id'] ?? null), 'report_type' => $type, 'filters' => json_encode($filters, JSON_THROW_ON_ERROR), 'snapshot_ref' => json_encode(['hash' => $expected, 'rows' => count($rows), 'employee_ids' => array_values(array_unique(array_column($rows, 'employee_id')))], JSON_THROW_ON_ERROR), 'state' => 'ready', 'file_id' => $file, 'expires_at' => $now->copy()->addDay(), 'created_at' => $now, 'updated_at' => $now]);
                $this->audit->record($actor, 'reporting.export_create', 'report_export', (string) $id);

                return $id;
            });

            return $id;
        } catch (Throwable $e) {
            $disk->delete($key);
            throw $e;
        }
    }

    public function prune(): int
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $count = 0;
        foreach (DB::table('report_exports')->where('state', 'ready')->where('expires_at', '<=', now('UTC'))->orderBy('id')->limit(100)->pluck('id') as $id) {
            $count += DB::transaction(function () use ($id): int {
                $row = DB::table('report_exports')->where('id', $id)->where('state', 'ready')->where('expires_at', '<=', now('UTC'))->lockForUpdate()->first();
                if ($row === null) {
                    return 0;
                }
                $file = DB::table('stored_files')->where('id', $row->file_id)->lockForUpdate()->first();
                if ($file !== null && preg_match('/^reports\\/[a-f0-9-]{36}\\.xlsx$/D', $file->storage_key) === 1) {
                    Storage::disk('report_exports')->delete($file->storage_key);
                    DB::table('stored_files')->where('id', $file->id)->update(['state' => 'deleted', 'updated_at' => now('UTC')]);
                }
                DB::table('report_exports')->where('id', $id)->update(['state' => 'expired', 'updated_at' => now('UTC')]);

                return 1;
            });
        }

        return $count;
    }

    public function download(int $actor, int $id): Response
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $row = DB::table('report_exports as e')->join('stored_files as f', 'f.id', '=', 'e.file_id')->where('e.id', $id)->where('e.requested_by', $actor)->where('e.state', 'ready')->where('e.expires_at', '>', now('UTC'))->where('f.state', 'ready')->first(['e.report_type', 'e.snapshot_ref', 'f.storage_key', 'f.sha256']);
        abort_if($row === null, 404);
        $scope = $this->scope->ids($actor, $row->report_type, true);
        $snapshot = json_decode((string) $row->snapshot_ref, true, 512, JSON_THROW_ON_ERROR);
        abort_if($scope === [] || ($scope !== null && array_diff($snapshot['employee_ids'], $scope) !== []), 403);
        abort_unless(preg_match('/^reports\/[a-f0-9-]{36}\.xlsx$/D', $row->storage_key) === 1, 404);
        $bytes = Storage::disk('report_exports')->get($row->storage_key);
        abort_unless(is_string($bytes) && hash_equals($row->sha256, hash('sha256', $bytes)), 404);
        $this->audit->record($actor, 'reporting.export_download', 'report_export', (string) $id);

        return response($bytes, 200, ['Content-Type' => self::MIME, 'Content-Disposition' => 'attachment; filename="quiznext-'.$row->report_type.'.xlsx"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
