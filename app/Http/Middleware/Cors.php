<?php

namespace App\Http\Middleware;

use Closure;

/**
 * CORS untuk production (domain frontend berbeda). Development memakai proxy Vite.
 * Origin diambil dari CORS_ALLOWED_ORIGINS (bukan "*"). Preflight OPTIONS dijawab 204.
 */
class Cors
{
    public function handle($request, Closure $next)
    {
        $origin = $request->headers->get('Origin');
        $allowed = config('cors.allowed_origins', []);
        $isAllowed = $origin && in_array($origin, $allowed, true);

        if ($request->isMethod('OPTIONS')) {
            $response = response('', 204);
        } else {
            $response = $next($request);
        }

        if ($isAllowed) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
            $response->headers->set('Access-Control-Allow-Methods', config('cors.allowed_methods'));
            $response->headers->set('Access-Control-Allow-Headers', config('cors.allowed_headers'));
            $response->headers->set('Access-Control-Max-Age', (string) config('cors.max_age'));
            $response->headers->set('Vary', 'Origin', false);
        }

        return $response;
    }
}
