<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Kelola akun staf (FR-30). Tidak ada endpoint hapus; nonaktifkan saja. */
class UserController extends Controller
{
    private const MESSAGES = [
        'name.required' => 'Nama wajib diisi.',
        'name.string' => 'Nama wajib diisi.',
        'name.max' => 'Nama maksimal 100 karakter.',
        'email.*' => 'Email tidak valid.',
        'role.*' => 'Pilih peran.',
        'password.*' => 'Password minimal 8 karakter.',
        'is_active.boolean' => 'Status aktif tidak valid.',
    ];

    /** GET /staff/users → User[] */
    public function index()
    {
        return response()->json(User::orderBy('id')->get());
    }

    /** POST /staff/users → 201 User */
    public function store(Request $request)
    {
        $input = $this->normalize($this->body($request));
        $data = Validator::make($input, [
            'name' => 'required|string|max:100',
            'email' => 'required|string|email|max:150',
            'role' => 'required|in:'.implode(',', User::ROLES),
            'password' => 'required|string|min:8',
            'is_active' => 'sometimes|boolean',
        ], self::MESSAGES)->validate();

        $this->ensureEmailUnique($data['email']);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'password' => Hash::make($data['password']),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        return response()->json($user->fresh(), 201);
    }

    /** PATCH /staff/users/{id} → User. Password kosong = tidak diganti. */
    public function update(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $input = $this->normalize($this->body($request));

        if (array_key_exists('password', $input) && ($input['password'] === null || $input['password'] === '')) {
            unset($input['password']);
        }

        $data = Validator::make($input, [
            'name' => 'sometimes|required|string|max:100',
            'email' => 'sometimes|required|string|email|max:150',
            'role' => 'sometimes|required|in:'.implode(',', User::ROLES),
            'password' => 'sometimes|string|min:8',
            'is_active' => 'sometimes|boolean',
        ], self::MESSAGES)->validate();

        if (array_key_exists('is_active', $data)) {
            $data['is_active'] = (bool) $data['is_active'];
        }

        // Owner tidak boleh menonaktifkan / menurunkan peran akunnya sendiri.
        if ($user->id === $this->userId($request)) {
            $deactivating = array_key_exists('is_active', $data) && ! $data['is_active'];
            $demoting = isset($data['role']) && $data['role'] !== User::ROLE_OWNER;
            if ($deactivating || $demoting) {
                return response()->json([
                    'message' => 'Kamu tidak bisa menonaktifkan atau menurunkan peran akunmu sendiri.',
                ], 409);
            }
        }

        if (isset($data['email'])) {
            $this->ensureEmailUnique($data['email'], $user->id);
        }
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        $user->fill($data)->save();

        return response()->json($user->fresh());
    }

    private function ensureEmailUnique(string $email, ?int $ignoreId = null): void
    {
        $exists = User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['email' => ['Email sudah dipakai akun lain.']]);
        }
    }

    private function normalize(array $input): array
    {
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }
        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = mb_strtolower(trim($input['email']));
        }

        return $input;
    }
}
