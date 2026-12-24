<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Factory as Auth;

/**
 * Wajib Bearer JWT yang valid. User dibaca ulang dari database di setiap request,
 * sehingga staf yang dinonaktifkan owner langsung ditolak (401).
 */
class Authenticate
{
    public function __construct(protected Auth $auth)
    {
    }

    public function handle($request, Closure $next, $guard = null)
    {
        $user = $this->auth->guard($guard)->user();

        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Sesi kamu sudah berakhir. Silakan login lagi.'], 401);
        }

        return $next($request);
    }
}
