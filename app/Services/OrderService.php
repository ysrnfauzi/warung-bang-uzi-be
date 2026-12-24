<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderService
{
    public function __construct(private PaymentService $payments)
    {
    }

    /* ------------------------------------------------------------------
     | Validasi
     * ------------------------------------------------------------------ */

    /**
     * Validasi nama & HP pemesan. Mengembalikan [data, errors].
     *
     * @return array{0: array{customer_name:?string, customer_phone:?string}, 1: array<string,string>}
     */
    public function validateCustomer(array $input): array
    {
        $errors = [];

        $name = $input['customer_name'] ?? null;
        $name = is_string($name) ? trim($name) : null;
        if ($name === null || $name === '') {
            $errors['customer_name'] = 'Nama pemesan wajib diisi.';
        } elseif (mb_strlen($name) > 100) {
            $errors['customer_name'] = 'Nama maksimal 100 karakter.';
        }

        $phone = $input['customer_phone'] ?? null;
        $phone = is_scalar($phone) ? trim((string) $phone) : null;
        if ($phone === '') {
            $phone = null;
        }
        if ($phone !== null && ! preg_match('/^\+?[0-9\s-]{8,20}$/', $phone)) {
            $errors['customer_phone'] = 'Nomor HP tidak valid.';
        }

        return [['customer_name' => $name, 'customer_phone' => $phone], $errors];
    }

    /**
     * Validasi item dan hitung baris pesanan dari harga di tabel menu_items (bukan dari request).
     *
     * @return array{0: array<int,array>, 1: array<string,string>}
     */
    public function buildLines($items): array
    {
        $errors = [];
        $lines = [];

        if (! is_array($items) || count($items) === 0) {
            return [[], ['items' => 'Pesanan masih kosong.']];
        }

        $ids = [];
        foreach ($items as $item) {
            if (is_array($item) && isset($item['menu_item_id']) && is_numeric($item['menu_item_id'])) {
                $ids[] = (int) $item['menu_item_id'];
            }
        }
        // Menu belum dihapus (SoftDeletes) dan kategorinya aktif.
        $menus = MenuItem::orderable()->whereIn('id', array_unique($ids))->get()->keyBy('id');

        foreach (array_values($items) as $i => $item) {
            if (! is_array($item)) {
                $errors["items.$i.menu_item_id"] = 'Menu tidak ditemukan.';
                continue;
            }

            $menuId = $item['menu_item_id'] ?? null;
            $menu = is_numeric($menuId) ? $menus->get((int) $menuId) : null;
            if (! $menu) {
                $errors["items.$i.menu_item_id"] = 'Menu tidak ditemukan.';
            } elseif (! $menu->is_available) {
                $errors["items.$i"] = $menu->name.' sedang habis.';
            }

            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($qty === false || $qty < 1 || $qty > 99) {
                $errors["items.$i.quantity"] = 'Jumlah harus 1–99.';
            }

            $notes = $item['notes'] ?? null;
            $notes = is_scalar($notes) ? trim((string) $notes) : null;
            if ($notes === '') {
                $notes = null;
            }
            if ($notes !== null && mb_strlen($notes) > 100) {
                $errors["items.$i.notes"] = 'Catatan maksimal 100 karakter.';
            }

            if ($menu && $qty !== false) {
                $unitPrice = (int) round((float) $menu->price);
                $lines[] = [
                    'menu_item_id' => $menu->id,
                    'menu_name' => $menu->name,
                    'unit_price' => $unitPrice,
                    'quantity' => (int) $qty,
                    'line_total' => $unitPrice * (int) $qty,
                    'notes' => $notes,
                ];
            }
        }

        return [$lines, $errors];
    }

    /** @return array{subtotal:int,tax:int,total:int} */
    public function totals(array $lines): array
    {
        $subtotal = array_sum(array_column($lines, 'line_total'));
        $tax = (int) round($subtotal * (float) config('payment.tax_rate', 0));

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    /** POST /orders/quote: hitung tanpa menyimpan. */
    public function quote(array $input): array
    {
        [$lines, $errors] = $this->buildLines($input['items'] ?? null);
        $this->throwIfErrors($errors);

        return ['lines' => $lines] + $this->totals($lines);
    }

    /**
     * Validasi pelanggan + item sekaligus. Mengembalikan [customer, lines].
     *
     * @param  array<string,string>  $extraErrors  error lain (mis. meja) yang ditampilkan bersama
     */
    public function validateOrderInput(array $input, array $extraErrors = []): array
    {
        [$customer, $customerErrors] = $this->validateCustomer($input);
        [$lines, $itemErrors] = $this->buildLines($input['items'] ?? null);

        $this->throwIfErrors($extraErrors + $customerErrors + $itemErrors);

        return [$customer, $lines];
    }

    public function throwIfErrors(array $errors): void
    {
        if ($errors) {
            throw ValidationException::withMessages(array_map(fn ($m) => [$m], $errors));
        }
    }

    /* ------------------------------------------------------------------
     | Order
     * ------------------------------------------------------------------ */

    /**
     * Simpan order + item + log status dalam satu transaksi, lalu minta QRIS pertama.
     * Bila gateway gagal, order dihapus lagi supaya pengunjung bisa mencoba ulang.
     *
     * @param  array  $attributes  channel, order_type, dining_table_id, cashier_id, device_token, customer_name, customer_phone
     */
    public function create(array $attributes, array $lines, ?int $changedBy = null): Order
    {
        $totals = $this->totals($lines);

        /** @var Order $order */
        $order = DB::transaction(function () use ($attributes, $lines, $totals, $changedBy) {
            $order = Order::create($attributes + [
                'order_code' => $this->nextOrderCode(),
                'status' => Order::STATUS_WAITING,
                'subtotal' => $totals['subtotal'],
                'total' => $totals['total'],
                'notes' => null,
            ]);

            foreach ($lines as $line) {
                $order->items()->create($line);
            }

            $order->statusLogs()->create([
                'from_status' => null,
                'to_status' => Order::STATUS_WAITING,
                'changed_by' => $changedBy,
            ]);

            return $order;
        });

        try {
            $this->payments->createPayment($order);
        } catch (Throwable $e) {
            $order->delete();
            throw $e;
        }

        return $order->fresh();
    }

    /**
     * Nomor urut harian aman dari race condition: baris counter dikunci (SELECT ... FOR UPDATE)
     * di dalam transaksi pembuatan order. Format: UZI + YYMMDD (Asia/Jakarta) + "-" + 4 digit.
     */
    public function nextOrderCode(): string
    {
        $local = Carbon::now(config('app.business_timezone'));
        $date = $local->toDateString();

        DB::table('order_sequences')->insertOrIgnore(['seq_date' => $date, 'last_number' => 0]);

        $row = DB::table('order_sequences')->where('seq_date', $date)->lockForUpdate()->first();
        $next = (int) $row->last_number + 1;
        DB::table('order_sequences')->where('seq_date', $date)->update(['last_number' => $next]);

        return 'UZI'.$local->format('ymd').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * QRIS baru untuk order yang sama. Mengembalikan [order, created].
     * created = false bila QRIS lama masih berlaku (dikembalikan apa adanya).
     */
    public function requestNewPayment(Order $order, ?int $changedBy = null): array
    {
        $this->payments->expireDuePayments($order);

        if (! $order->isPayable()) {
            throw new ConflictHttpException('Pesanan ini tidak bisa dibayar lagi.');
        }

        $latest = $order->latestPayment()->first();
        if ($latest && $latest->isPending() && ! $latest->isPastExpiry()) {
            return [$order, false];
        }

        if ($order->status === Order::STATUS_EXPIRED) {
            DB::transaction(function () use ($order, $changedBy) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                if ($locked->status !== Order::STATUS_EXPIRED) {
                    throw new ConflictHttpException('Pesanan ini tidak bisa dibayar lagi.');
                }
                $locked->transitionTo(Order::STATUS_WAITING, $changedBy);
            });
            $order->refresh();
        }

        $this->payments->createPayment($order);

        return [$order->fresh(), true];
    }

    /** Batalkan order yang belum dibayar. Payment pending → expired (dan dibatalkan di gateway). */
    public function cancel(Order $order, ?int $changedBy = null): Order
    {
        DB::transaction(function () use ($order, $changedBy) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked->isPayable()) {
                throw new ConflictHttpException('Pesanan yang sudah dibayar tidak bisa dibatalkan.');
            }
            $locked->transitionTo(Order::STATUS_CANCELLED, $changedBy);
        });

        $order->refresh();
        $this->payments->cancelPendingPayments($order);

        return $order->fresh();
    }

    /** Dapur: hanya maju satu langkah dibayar → diproses → siap → selesai. */
    public function advanceKitchenStatus(Order $order, string $to, int $changedBy): Order
    {
        $from = array_search($to, Order::KITCHEN_FLOW, true);

        DB::transaction(function () use ($order, $from, $to, $changedBy) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if ($from === false || $locked->status !== $from) {
                throw new ConflictHttpException('Status pesanan sudah berubah. Muat ulang layar.');
            }
            $locked->transitionTo($to, $changedBy);
        });

        return $order->fresh();
    }

    /** Payment pending terakhir untuk cek status manual. */
    public function latestPendingPayment(Order $order): ?Payment
    {
        return $order->payments()->where('status', Payment::STATUS_PENDING)->orderByDesc('id')->first();
    }
}
