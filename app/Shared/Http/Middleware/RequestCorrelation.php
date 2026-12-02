<?php

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestCorrelation
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid();
        $request->attributes->set('request_id', $id);
        Context::add('request_id', $id);

        try {
            $response = $next($request);
            $response->headers->set('X-Request-ID', $id);

            return $response;
        } finally {
            Context::forget('request_id');
        }
    }
}
