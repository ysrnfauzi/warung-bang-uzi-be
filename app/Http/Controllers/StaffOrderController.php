<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\Request;

/** Panel kasir: buat & pantau order. */
class StaffOrderController extends Controller
{
    public function __construct(private OrderService $orders, private PaymentService $payments)
    {
    }

    /** GET /staff/orders?date=YYYY-MM-DD → StaffOrder[] satu hari, urut created_at turun. (FR-22) */
    public function index(Request $request)
    {
        [$start, $end] = $this->businessDayRange($request->query('date'));

        // Supaya QRIS yang lewat batas langsung tampil kedaluwarsa di daftar kasir.
        $this->payments->expireOverdue();

        $orders = Order::with(Order::STAFF_RELATIONS)
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json($orders->map(fn (Order $o) => $o->toStaffArray())->values());
    }

    /** POST /staff/orders → 201 StaffOrder. (FR-20) */
    public function store(Request $request)
    {
        $input = $this->body($request);
        $errors = [];
        $tableId = null;

        $type = $input['order_type'] ?? null;
        if (! in_array($type, [Order::TYPE_DINE_IN, Order::TYPE_TAKEAWAY], true)) {
            $errors['order_type'] = 'Pilih jenis pesanan.';
        } elseif ($type === Order::TYPE_DINE_IN) {
            $rawTable = $input['dining_table_id'] ?? null;
            if ($rawTable === null || $rawTable === '' || ! is_numeric($rawTable)) {
                $errors['dining_table_id'] = 'Pilih nomor meja.';
            } else {
                $table = DiningTable::find((int) $rawTable);
                if (! $table) {
                    $errors['dining_table_id'] = 'Pilih nomor meja.';
                } elseif (! $table->is_active) {
                    $errors['dining_table_id'] = "Meja {$table->table_number} sedang nonaktif.";
                } else {
                    $tableId = $table->id;
                }
            }
        }

        [$customer, $lines] = $this->orders->validateOrderInput($input, $errors);

        $userId = $this->userId($request);
        $order = $this->orders->create($customer + [
            'dining_table_id' => $tableId, // bungkus → null
            'cashier_id' => $userId,
            'channel' => Order::CHANNEL_KASIR,
            'order_type' => $type,
            'device_token' => null,
        ], $lines, $userId);

        return response()->json($order->toStaffArray(), 201);
    }

    /** GET /staff/orders/{code} → StaffOrder. Di-poll tiap 3 detik di layar QRIS kasir. (FR-21) */
    public function show(string $code)
    {
        $order = $this->findOrderOrFail($code);
        $this->payments->expireDuePayments($order);

        return response()->json($order->fresh()->toStaffArray());
    }

    /** POST /staff/orders/{code}/check-status: tanya gateway sekarang. (FR-23) */
    public function checkStatus(string $code)
    {
        $order = $this->findOrderOrFail($code);

        $payment = $this->orders->latestPendingPayment($order);
        if ($payment) {
            $this->payments->syncWithGateway($payment);
        }
        $this->payments->expireDuePayments($order);

        return response()->json($order->fresh()->toStaffArray());
    }

    /** POST /staff/orders/{code}/payments → QRIS baru. (FR-17) */
    public function newPayment(Request $request, string $code)
    {
        $order = $this->findOrderOrFail($code);
        [$order, $created] = $this->orders->requestNewPayment($order, $this->userId($request));

        return response()->json($order->toStaffArray(), $created ? 201 : 200);
    }

    /** POST /staff/orders/{code}/cancel (log changed_by = user). */
    public function cancel(Request $request, string $code)
    {
        $order = $this->findOrderOrFail($code);

        return response()->json($this->orders->cancel($order, $this->userId($request))->toStaffArray());
    }
}
