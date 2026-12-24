<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tymon\JWTAuth\Exceptions\JWTException;

class AuthController extends Controller
{
    /** POST /auth/login */
    public function login(Request $request)
    {
        $errors = [];
        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');

        if ($email === '') {
            $errors['email'] = ['Email wajib diisi.'];
        }
        if ($password === '') {
            $errors['password'] = ['Password wajib diisi.'];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();

        // Jangan bedakan email atau password yang salah.
        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['email' => ['Email atau password salah.']]);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Akun ini dinonaktifkan. Hubungi owner.'], 403);
        }

        $token = auth()->login($user);

        return response()->json($this->session($token, $user));
    }

    /**
     * POST /auth/refresh
     * Token lama boleh sudah kedaluwarsa asal masih dalam refresh_ttl. Token lama masuk blacklist.
     */
    public function refresh()
    {
        $unauthorized = response()->json(['message' => 'Sesi kamu sudah berakhir. Silakan login lagi.'], 401);

        try {
            $token = auth()->refresh();
            $userId = auth()->setToken($token)->getPayload()->get('sub');
        } catch (JWTException $e) {
            return $unauthorized;
        }

        $user = User::find($userId);
        if (! $user || ! $user->is_active) {
            try {
                auth()->setToken($token)->invalidate();
            } catch (JWTException $e) {
                // abaikan
            }

            return $unauthorized;
        }

        return response()->json($this->session($token, $user));
    }

    /** POST /auth/logout → 204 */
    public function logout()
    {
        try {
            auth()->logout();
        } catch (JWTException $e) {
            // Token sudah tidak berlaku; tetap anggap berhasil keluar.
        }

        return response('', 204);
    }

    /** GET /auth/me */
    public function me(Request $request)
    {
        return response()->json($request->user());
    }

    private function session(string $token, User $user): array
    {
        return [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth()->factory()->getTTL() * 60,
            'user' => $user,
        ];
    }
}
