<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Kelola kategori menu (FR-28). */
class CategoryController extends Controller
{
    private const MESSAGES = [
        'name.required' => 'Nama kategori wajib diisi.',
        'name.string' => 'Nama kategori wajib diisi.',
        'name.max' => 'Nama kategori maksimal 50 karakter.',
        'sort_order.integer' => 'Urutan harus angka bulat.',
        'is_active.boolean' => 'Status aktif tidak valid.',
    ];

    /** GET /staff/categories → semua kategori, urut sort_order. */
    public function index()
    {
        return response()->json(Category::orderBy('sort_order')->orderBy('id')->get());
    }

    /** POST /staff/categories (owner) → 201 Category */
    public function store(Request $request)
    {
        $input = $this->trimName($this->body($request));
        $data = Validator::make($input, [
            'name' => 'required|string|max:50',
            'sort_order' => 'sometimes|nullable|integer',
            'is_active' => 'sometimes|boolean',
        ], self::MESSAGES)->validate();

        if (! isset($data['sort_order'])) {
            $data['sort_order'] = ((int) Category::max('sort_order')) + 1;
        }
        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        return response()->json(Category::create($data)->fresh(), 201);
    }

    /** PATCH /staff/categories/{id} (owner): ubah name, sort_order, is_active. */
    public function update(Request $request, int $id)
    {
        $category = Category::findOrFail($id);
        $input = $this->trimName($this->body($request));

        $data = Validator::make($input, [
            'name' => 'sometimes|required|string|max:50',
            'sort_order' => 'sometimes|required|integer',
            'is_active' => 'sometimes|boolean',
        ], self::MESSAGES + ['sort_order.required' => 'Urutan harus angka bulat.'])->validate();

        if (array_key_exists('is_active', $data)) {
            $data['is_active'] = (bool) $data['is_active'];
        }

        $category->fill($data)->save();

        return response()->json($category->fresh());
    }

    private function trimName(array $input): array
    {
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        return $input;
    }
}
