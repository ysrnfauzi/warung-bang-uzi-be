<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Layar dapur: hanya order yang sudah lunas. */
class KitchenController extends Controller
{
    public function __construct(private OrderService $orders)
    {
    }

    /** GET /staff/kitchen → order dibayar/diproses/siap, urut paid_at naik. (FR-26) */
    public function index()
    {
        $orders = Order::with(Order::STAFF_RELATIONS)
            ->whereIn('status', Order::KITCHEN_STATUSES)
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        return response()->json($orders->map(fn (Order $o) => $o->toStaffArray())->values());
    }

    /** POST /staff/orders/{code}/status { status } → StaffOrder. (FR-27) */
    public function updateStatus(Request $request, string $code)
    {
        $to = $request->input('status');
        if (! in_array($to, array_values(Order::KITCHEN_FLOW), true)) {
            throw ValidationException::withMessages(['status' => ['Status tidak valid.']]);
        }

        $order = $this->findOrderOrFail($code);
        $order = $this->orders->advanceKitchenStatus($order, $to, $this->userId($request));

        return response()->json($order->toStaffArray());
    }
}
