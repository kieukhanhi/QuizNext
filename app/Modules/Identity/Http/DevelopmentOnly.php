<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\ProductionWebAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DevelopmentOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        // Production requires explicit opt-in plus HTTPS, encrypted sessions and an allowlisted DB.
        abort_unless(app()->environment('local', 'testing') || app(ProductionWebAccess::class)->enabled(), 404);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
