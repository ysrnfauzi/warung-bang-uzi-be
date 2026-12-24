<?php

namespace App\Services;

use App\Models\MenuItem;
use Illuminate\Validation\ValidationException;

/**
 * Foto menu dikirim frontend sebagai data URL di field JSON image_path
 * ("data:image/jpeg;base64,..."). Disimpan di public/storage/menu.
 */
class MenuImageStorage
{
    private const MAX_BYTES = 1024 * 1024; // 1 MB

    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Tentukan nilai kolom image_path dari input.
     * - data URL  → simpan file baru, kembalikan path relatif (mis. "menu/abc.jpg")
     * - sama dengan URL yang sudah tersimpan → tetap
     * - URL http(s) lain → disimpan apa adanya
     * - null/""  → hapus foto
     *
     * @param  string|null  $current  nilai mentah kolom saat ini
     */
    public function resolve($input, ?string $current): ?string
    {
        if ($input === null || $input === '') {
            return null;
        }

        if (! is_string($input)) {
            $this->fail('Foto tidak valid.');
        }

        if (str_starts_with($input, 'data:image/')) {
            return $this->storeDataUrl($input);
        }

        if ($current !== null && ($input === $current || $input === MenuItem::publicUrl($current))) {
            return $current;
        }

        if (preg_match('#^https?://#i', $input) && strlen($input) <= 255) {
            return $input;
        }

        $this->fail('Foto tidak valid.');
    }

    /** Hapus file lama bila tersimpan lokal dan sudah tidak dipakai. */
    public function deleteIfReplaced(?string $old, ?string $new): void
    {
        if ($old === null || $old === $new || preg_match('#^https?://#i', $old)) {
            return;
        }

        $path = $this->publicStoragePath($old);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function storeDataUrl(string $dataUrl): string
    {
        if (! preg_match('#^data:(image/[a-z+.-]+);base64,(.+)$#is', $dataUrl, $m)) {
            $this->fail('Foto tidak valid.');
        }

        $binary = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
        if ($binary === false) {
            $this->fail('Foto tidak valid.');
        }
        if (strlen($binary) > self::MAX_BYTES) {
            $this->fail('Ukuran foto maksimal 1 MB.');
        }

        // Cek isi file sebenarnya, bukan hanya header data URL.
        $info = @getimagesizefromstring($binary);
        $mime = $info['mime'] ?? null;
        if (! isset(self::TYPES[$mime])) {
            $this->fail('Format foto harus JPG, PNG, atau WebP.');
        }

        $relative = 'menu/'.bin2hex(random_bytes(12)).'.'.self::TYPES[$mime];
        $path = $this->publicStoragePath($relative);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $binary);

        return $relative;
    }

    private function publicStoragePath(string $relative): string
    {
        return base_path('public/storage/'.ltrim($relative, '/'));
    }

    /** @return never */
    private function fail(string $message): void
    {
        throw ValidationException::withMessages(['image_path' => [$message]]);
    }
}
