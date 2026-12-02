<?php

namespace App\Shared\Http;

use Illuminate\Http\JsonResponse as Response;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class JsonResponse
{
    public static function requestId(Request $request): string
    {
        $id = $request->attributes->get('request_id');
        if (! is_string($id)) {
            $id = (string) Str::uuid();
            $request->attributes->set('request_id', $id);
        }

        return $id;
    }

    /** @param array<string, mixed> $data */
    public static function success(Request $request, array $data, int $status = 200): Response
    {
        $id = self::requestId($request);

        return response()->json(['data' => $data, 'meta' => ['request_id' => $id]], $status)
            ->header('X-Request-ID', $id)
            ->header('Cache-Control', 'no-store, private');
    }
}
