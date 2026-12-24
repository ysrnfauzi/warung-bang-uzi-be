<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use App\Models\User;
use App\Services\MenuImageStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Kelola menu (FR-24, FR-28). */
class MenuItemController extends Controller
{
    private const MESSAGES = [
        'name.required' => 'Nama menu wajib diisi.',
        'name.string' => 'Nama menu wajib diisi.',
        'name.max' => 'Nama menu maksimal 100 karakter.',
        'category_id.*' => 'Pilih kategori.',
        'price.*' => 'Harga harus angka bulat 0 – 10.000.000.',
        'description.string' => 'Deskripsi tidak valid.',
        'description.max' => 'Deskripsi maksimal 500 karakter.',
        'is_available.boolean' => 'Ketersediaan tidak valid.',
    ];

    public function __construct(private MenuImageStorage $images)
    {
    }

    /** GET /staff/menu-items → semua menu belum dihapus, termasuk yang kategorinya nonaktif. */
    public function index()
    {
        return response()->json(MenuItem::orderBy('category_id')->orderBy('id')->get());
    }

    /** POST /staff/menu-items (owner) → 201 MenuItem */
    public function store(Request $request)
    {
        $input = $this->normalize($this->body($request));
        $data = Validator::make($input, $this->rules(false), self::MESSAGES)->validate();

        $data['is_available'] = array_key_exists('is_available', $data) ? (bool) $data['is_available'] : true;
        $data['image_path'] = $this->images->resolve($input['image_path'] ?? null, null);

        $item = MenuItem::create($data);

        return response()->json($item->fresh(), 201);
    }

    /**
     * PATCH /staff/menu-items/{id} → MenuItem
     * Kasir hanya boleh mengirim { is_available } (tandai habis, FR-24).
     */
    public function update(Request $request, int $id)
    {
        $item = MenuItem::findOrFail($id);
        $input = $this->normalize($this->body($request));

        if ($request->user()->role === User::ROLE_KASIR) {
            $keys = array_keys($input);
            if ($keys !== ['is_available']) {
                return response()->json(['message' => 'Kasir hanya bisa mengubah ketersediaan menu.'], 403);
            }
        }

        $data = Validator::make($input, $this->rules(true), self::MESSAGES)->validate();
        if (array_key_exists('is_available', $data)) {
            $data['is_available'] = (bool) $data['is_available'];
        }

        $oldImage = $item->rawImagePath();
        if (array_key_exists('image_path', $input)) {
            $data['image_path'] = $this->images->resolve($input['image_path'], $oldImage);
        }

        $item->fill($data)->save();

        if (array_key_exists('image_path', $data)) {
            $this->images->deleteIfReplaced($oldImage, $data['image_path']);
        }

        return response()->json($item->fresh());
    }

    /** DELETE /staff/menu-items/{id} (owner) → soft delete. */
    public function destroy(int $id)
    {
        MenuItem::findOrFail($id)->delete();

        return response()->json(['message' => 'Menu dihapus.']);
    }

    private function rules(bool $partial): array
    {
        $req = $partial ? 'sometimes|required' : 'required';

        return [
            'name' => "$req|string|max:100",
            'category_id' => "$req|integer|exists:categories,id",
            'price' => "$req|integer|min:0|max:10000000",
            'description' => 'sometimes|nullable|string|max:500',
            'is_available' => 'sometimes|boolean',
        ];
    }

    private function normalize(array $input): array
    {
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }
        if (array_key_exists('description', $input) && is_string($input['description'])) {
            $input['description'] = trim($input['description']) === '' ? null : trim($input['description']);
        }
        // Harga dari frontend bisa berupa number 25000 atau string "25000.00".
        if (isset($input['price']) && is_string($input['price']) && preg_match('/^\d+(\.0+)?$/', $input['price'])) {
            $input['price'] = (int) $input['price'];
        }
        if (isset($input['price']) && is_float($input['price']) && floor($input['price']) == $input['price']) {
            $input['price'] = (int) $input['price'];
        }

        return $input;
    }
}
