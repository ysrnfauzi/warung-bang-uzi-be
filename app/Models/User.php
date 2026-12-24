<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Laravel\Lumen\Auth\Authorizable;
use Tymon\JWTAuth\Contracts\JWTSubject;

/**
 * Akun staf (owner, kasir, dapur). Pengunjung tidak punya akun.
 */
class User extends Model implements AuthenticatableContract, AuthorizableContract, JWTSubject
{
    use Authenticatable, Authorizable;

    public const ROLE_OWNER = 'owner';
    public const ROLE_KASIR = 'kasir';
    public const ROLE_DAPUR = 'dapur';
    public const ROLES = [self::ROLE_OWNER, self::ROLE_KASIR, self::ROLE_DAPUR];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'created_at', 'updated_at'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        // Hanya informasi; server tetap mengecek role & is_active dari DB di tiap request.
        return ['role' => $this->role];
    }

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }
}
