<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Kelola meja & QR (FR-29). */
class TableController extends Controller
{
    private const MESSAGES = [
        'table_number.required' => 'Nomor meja wajib diisi.',
        'table_number.string' => 'Nomor meja wajib diisi.',
        'table_number.max' => 'Nomor meja maksimal 10 karakter.',
        'capacity.*' => 'Kapasitas 1 – 50 kursi.',
        'is_active.boolean' => 'Status aktif tidak valid.',
    ];

    /** GET /staff/tables → StaffTable[] (dengan orders_today). */
    public function index()
    {
        return response()->json($this->query()->orderBy('id')->get());
    }

    /** POST /staff/tables (owner) → 201 StaffTable. Server membuat qr_token. */
    public function store(Request $request)
    {
        $input = $this->normalize($this->body($request));
        $data = Validator::make($input, [
            'table_number' => 'required|string|max:10',
            'capacity' => 'required|integer|min:1|max:50',
            'is_active' => 'sometimes|boolean',
        ], self::MESSAGES)->validate();

        $this->ensureUnique($data['table_number']);

        $table = DiningTable::create([
            'table_number' => $data['table_number'],
            'capacity' => $data['capacity'],
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'qr_token' => DiningTable::generateToken(),
        ]);

        return response()->json($this->find($table->id), 201);
    }

    /** PATCH /staff/tables/{id} (owner): ubah table_number, capacity, is_active. */
    public function update(Request $request, int $id)
    {
        $table = DiningTable::findOrFail($id);
        $input = $this->normalize($this->body($request));

        $data = Validator::make($input, [
            'table_number' => 'sometimes|required|string|max:10',
            'capacity' => 'sometimes|required|integer|min:1|max:50',
            'is_active' => 'sometimes|boolean',
        ], self::MESSAGES)->validate();

        if (isset($data['table_number'])) {
            $this->ensureUnique($data['table_number'], $table->id);
        }
        if (array_key_exists('is_active', $data)) {
            $data['is_active'] = (bool) $data['is_active'];
        }

        $table->fill($data)->save();

        return response()->json($this->find($table->id));
    }

    /** POST /staff/tables/{id}/rotate-token (owner): token lama langsung tidak berlaku. */
    public function rotateToken(int $id)
    {
        $table = DiningTable::findOrFail($id);
        $table->qr_token = DiningTable::generateToken();
        $table->save();

        return response()->json($this->find($table->id));
    }

    /** Query StaffTable: orders_today = jumlah order hari ini (Asia/Jakarta), semua status. */
    private function query()
    {
        [$start, $end] = $this->businessDayRange();

        return DiningTable::query()->withCount(['orders as orders_today' => function ($q) use ($start, $end) {
            $q->whereBetween('created_at', [$start, $end]);
        }]);
    }

    private function find(int $id): DiningTable
    {
        return $this->query()->findOrFail($id);
    }

    private function ensureUnique(string $number, ?int $ignoreId = null): void
    {
        $exists = DiningTable::where('table_number', $number)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['table_number' => ["Meja {$number} sudah ada."]]);
        }
    }

    private function normalize(array $input): array
    {
        if (isset($input['table_number']) && is_string($input['table_number'])) {
            $input['table_number'] = mb_strtoupper(trim($input['table_number']));
        }

        return $input;
    }
}
