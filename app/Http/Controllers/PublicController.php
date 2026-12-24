<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DiningTable;
use App\Models\MenuItem;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Data publik untuk halaman pengunjung (tanpa login). */
class PublicController extends Controller
{
    /** GET /tables/{qr_token} → PublicTable. 404 bila token salah atau meja nonaktif. (FR-01) */
    public function table(string $token)
    {
        $table = DiningTable::where('qr_token', $token)->where('is_active', true)->first();
        if (! $table) {
            throw new NotFoundHttpException('QR meja tidak valid. Silakan pesan lewat kasir.');
        }

        return response()->json($table->toPublicArray());
    }

    /** GET /categories → kategori aktif, urut sort_order. (FR-02) */
    public function categories()
    {
        return response()->json(
            Category::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
        );
    }

    /** GET /menu-items → menu belum dihapus & kategori aktif. Menu habis tetap dikirim. (FR-02, 03) */
    public function menuItems()
    {
        return response()->json(
            MenuItem::orderable()->orderBy('category_id')->orderBy('id')->get()
        );
    }
}
