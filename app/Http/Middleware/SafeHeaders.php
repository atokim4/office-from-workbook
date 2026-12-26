<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SafeHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'same-origin', 'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
        ]);
        if ($request->is('api/*')) {
            // Names, prices and pay must not stay in a shared browser's cache.
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }
}
