<?php

namespace App\Modules\Passport\Http;

use App\Modules\Passport\Application\PassportService;
use App\Shared\Infrastructure\PassportEvidenceStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final class EvidenceController
{
    public function upload(Request $request, int $submission, PassportService $service, PassportEvidenceStore $store): RedirectResponse
    {
        $request->validate(['image' => ['required', 'file', 'max:5120']]);
        $file = $request->file('image');
        abort_unless($file instanceof UploadedFile, 422);
        $actor = (int) $request->user()->getAuthIdentifier();
        $stored = null;
        try {
            DB::transaction(function () use ($actor, $submission, $service, $store, $file, &$stored): void {
                $service->requireDraft($actor, $submission);
                abort_if(DB::table('passport_submission_files')->where('submission_id', $submission)->count() >= 3, 422, 'Maximum three images.');
                $stored = $store->upload($actor, $file);
                DB::table('passport_submission_files')->insert(['submission_id' => $submission, 'file_id' => $stored, 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (Throwable $e) {
            // Store handles failures during its own transaction; outer rollback may remove metadata.
            if ($stored !== null) {
                $store->cleanupLast();
            }
            throw $e;
        }

        return redirect('/passport/submissions/'.$submission)->with('status', 'Đã lưu minh chứng.');
    }

    public function download(Request $request, int $submission, int $file, PassportService $service, PassportEvidenceStore $store): Response
    {
        $row = DB::table('passport_submissions')->where('id', $submission)->where('origin', 'native')->first();
        abort_if($row === null || ! $service->canRead((int) $request->user()->getAuthIdentifier(), (int) $row->employee_id) || ! DB::table('passport_submission_files')->where('submission_id', $submission)->where('file_id', $file)->exists(), 404);

        return $store->response($file);
    }
}
