<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiningTable extends Model
{
    protected $fillable = ['table_number', 'qr_token', 'capacity', 'is_active'];

    protected $hidden = ['created_at', 'updated_at'];

    protected $casts = [
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    /** Token acak 32 karakter [a-z0-9] dari CSPRNG. */
    public static function generateToken(): string
    {
        do {
            $token = bin2hex(random_bytes(16));
        } while (static::where('qr_token', $token)->exists());

        return $token;
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /** Bentuk PublicTable untuk pengunjung. */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'table_number' => $this->table_number,
            'qr_token' => $this->qr_token,
        ];
    }
}
