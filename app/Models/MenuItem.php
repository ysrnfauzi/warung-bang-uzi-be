<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItem extends Model
{
    use SoftDeletes;

    protected $fillable = ['category_id', 'name', 'description', 'price', 'image_path', 'is_available'];

    protected $hidden = ['created_at', 'updated_at', 'deleted_at'];

    protected $casts = [
        'category_id' => 'integer',
        'price' => 'decimal:2',
        'is_available' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /** Menu yang boleh tampil/dipesan pengunjung: belum dihapus dan kategorinya aktif. */
    public function scopeOrderable($query)
    {
        return $query->whereHas('category', function ($q) {
            $q->where('is_active', true);
        });
    }

    /**
     * image_path dikirim sebagai URL yang bisa langsung dipakai di <img src>.
     * Kolom menyimpan path relatif di storage publik (mis. "menu/abc.jpg") atau URL absolut.
     */
    public function getImagePathAttribute($value): ?string
    {
        return static::publicUrl($value);
    }

    public static function publicUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return rtrim(config('app.url'), '/').'/storage/'.ltrim($path, '/');
    }

    /** Nilai mentah kolom image_path (path relatif atau URL). */
    public function rawImagePath(): ?string
    {
        return $this->getRawOriginal('image_path');
    }
}
