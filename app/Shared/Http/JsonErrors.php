<?php

namespace App\Shared\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse as Response;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class JsonErrors
{
    public static function render(Throwable $e, Request $request): Response
    {
        $status = match (true) {
            $e instanceof AuthenticationException => 401,
            $e instanceof AuthorizationException => 403,
            $e instanceof ModelNotFoundException => 404,
            $e instanceof TokenMismatchException => 419,
            $e instanceof ValidationException => 422,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => 500,
        };
        [$code, $message] = match ($status) {
            400 => ['BAD_REQUEST', 'Yêu cầu không hợp lệ'],
            401 => ['AUTH_REQUIRED', 'Vui lòng xác thực'],
            403 => ['FORBIDDEN', 'Không có quyền'],
            404 => ['NOT_FOUND', 'Không tìm thấy'],
            405 => ['METHOD_NOT_ALLOWED', 'Phương thức không hỗ trợ'],
            409 => ['VERSION_CONFLICT', 'Xung đột trạng thái'],
            419 => ['SESSION_EXPIRED', 'Phiên đã hết hạn'],
            422 => ['VALIDATION_FAILED', 'Dữ liệu chưa hợp lệ'],
            429 => ['RATE_LIMITED', 'Vui lòng thử lại sau'],
            default => ['SERVER_ERROR', 'Lỗi hệ thống'],
        };
        $error = ['code' => $code, 'message' => $message];
        if ($e instanceof ValidationException) {
            $error['fields'] = array_map(static fn (): array => ['Giá trị không hợp lệ'], $e->errors());
        }
        $id = JsonResponse::requestId($request);
        $response = response()->json(['error' => $error, 'meta' => ['request_id' => $id]], $status)
            ->header('X-Request-ID', $id)
            ->header('Cache-Control', 'no-store, private');
        if ($e instanceof HttpExceptionInterface) {
            foreach ($e->getHeaders() as $name => $value) {
                if (in_array(strtolower($name), ['retry-after', 'allow'], true)) {
                    $response->headers->set($name, $value);
                }
            }
        }

        return $response;
    }
}
