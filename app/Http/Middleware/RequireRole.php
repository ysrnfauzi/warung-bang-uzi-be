<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;

/**
 * Pemakaian: 'role:kasir,dapur'. Owner selalu boleh.
 * Peran dibaca dari database (bukan dari payload JWT).
 */
class RequireRole
{
    public function handle($request, Closure $next, ...$roles)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Sesi kamu sudah berakhir. Silakan login lagi.'], 401);
        }

        if ($user->role !== User::ROLE_OWNER && ! in_array($user->role, $roles, true)) {
            return response()->json(['message' => 'Kamu tidak punya akses ke fitur ini.'], 403);
        }

        return $next($request);
    }
}
