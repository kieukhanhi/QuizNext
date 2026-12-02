<?php

namespace App\Modules\Organization\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ImportController
{
    public function store(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, 'organization.import'), 403);
        $input = $request->validate(['file' => ['required', 'file', 'max:1024', 'extensions:csv']]);
        $file = $input['file'];
        $handle = fopen($file->getPathname(), 'r');
        abort_if($handle === false, 422);
        $rows = [];
        $codes = [];
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            }
            if ($header !== ['code', 'full_name', 'employment_status']) {
                throw ValidationException::withMessages(['file' => 'Header bắt buộc: code,full_name,employment_status']);
            }
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $line = count($rows) + 2;
                if (count($row) !== 3 || count($rows) >= 1000 || ! mb_check_encoding(implode('', $row), 'UTF-8')) {
                    throw ValidationException::withMessages(['file' => "Dòng $line không hợp lệ hoặc vượt giới hạn 1000 dòng."]);
                }
                $data = array_combine($header, $row);
                $valid = Validator::make($data, ['code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D'], 'full_name' => ['required', 'string', 'max:255'], 'employment_status' => ['required', 'in:active,leave,inactive,resigned']])->passes();
                if (! $valid || isset($codes[$data['code']]) || DB::table('employees')->where('code', $data['code'])->exists()) {
                    throw ValidationException::withMessages(['file' => "Dòng $line sai định dạng hoặc trùng mã. Không nhập bản ghi nào."]);
                }
                $codes[$data['code']] = true;
                $rows[] = $data;
            }
        } finally {
            fclose($handle);
        }
        DB::transaction(function () use ($rows, $actor, $audit): void {
            foreach ($rows as $row) {
                $id = DB::table('employees')->insertGetId([...$row, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
                $audit->record($actor, 'organization.employee_import', 'employee', (string) $id);
            }
        });

        return redirect('/admin/employees')->with('status', 'Đã nhập '.count($rows).' nhân viên.');
    }
}
