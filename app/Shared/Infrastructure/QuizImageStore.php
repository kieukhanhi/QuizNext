<?php

namespace App\Shared\Infrastructure;

use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

final class QuizImageStore
{
    private const PREFIX = 'raster/';

    public function catalog(): array
    {
        return DB::table('stored_files')->where('state', 'ready')->where('storage_key', 'like', self::PREFIX.'%')->orderByDesc('id')->limit(100)->get(['id', 'original_name'])->map(fn ($row) => (array) $row)->all();
    }

    public function requireReady(int $id): stdClass
    {
        $row = DB::table('stored_files')->where('id', $id)->where('state', 'ready')->where('mime_type', 'image/png')->first();
        abort_unless($row !== null && preg_match('/^raster\/[a-f0-9-]{36}\.png$/D', (string) $row->storage_key) === 1, 404);

        return $row;
    }

    public function upload(int $actor, UploadedFile $file): int
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        if (! extension_loaded('gd')) {
            throw ValidationException::withMessages(['image' => 'Cần bật extension GD trong PHP để xử lý ảnh.']);
        }
        $extension = strtolower($file->getClientOriginalExtension());
        $bytes = $file->get();
        if (! is_string($bytes) || strlen($bytes) > 5 * 1024 * 1024 || ! in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            throw ValidationException::withMessages(['image' => 'Chỉ hỗ trợ PNG/JPEG tối đa 5 MB.']);
        }
        $size = @getimagesizefromstring($bytes);
        if ($size === false || ! in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || ($extension === 'png') !== ($size[2] === IMAGETYPE_PNG) || $size[0] < 1 || $size[1] < 1 || $size[0] > 4000 || $size[1] > 4000 || $size[0] * $size[1] > 4000000) {
            throw ValidationException::withMessages(['image' => 'Ảnh không hợp lệ hoặc vượt giới hạn kích thước.']);
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages(['image' => 'Không giải mã được ảnh.']);
        }
        ob_start();
        try {
            imagesavealpha($image, true);
            $ok = imagepng($image);
            $encoded = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $ok || ! is_string($encoded) || strlen($encoded) > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['image' => 'Không thể mã hóa lại ảnh trong giới hạn cho phép.']);
        }
        $key = self::PREFIX.Str::uuid().'.png';
        $name = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?? 'image.png', 0, 255);
        $disk = Storage::disk('quiz_images');
        $disk->put($key, $encoded);
        try {
            return DB::transaction(function () use ($actor, $name, $key, $encoded): int {
                $id = (int) DB::table('stored_files')->insertGetId(['storage_key' => $key, 'original_name' => $name, 'mime_type' => 'image/png', 'byte_size' => strlen($encoded), 'sha256' => hash('sha256', $encoded), 'state' => 'ready', 'uploaded_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                app(AuditWriter::class)->record($actor, 'question_bank.image_upload', 'stored_file', (string) $id);

                return $id;
            });
        } catch (Throwable $e) {
            $disk->delete($key);
            throw $e;
        }
    }

    public function response(int $id): Response
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $row = $this->requireReady($id);
        $disk = Storage::disk('quiz_images');
        abort_unless($disk->exists($row->storage_key), 404);
        $bytes = $disk->get($row->storage_key);
        abort_unless(is_string($bytes) && hash_equals((string) $row->sha256, hash('sha256', $bytes)), 404);

        return response($bytes, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'inline; filename="question.png"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
