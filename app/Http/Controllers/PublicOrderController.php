<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Order dari halaman pengunjung (scan QR meja, tanpa login). */
class PublicOrderController extends Controller
{
    public function __construct(private OrderService $orders, private PaymentService $payments)
    {
    }

    /** POST /orders/quote: hitung total dari harga server, tidak menyimpan apa pun. (FR-11) */
    public function quote(Request $request)
    {
        return response()->json($this->orders->quote($this->body($request)));
    }

    /** POST /orders → 201 OrderDetail. Buat order + QRIS pertama. (FR-12) */
    public function store(Request $request)
    {
        $input = $this->body($request);

        // 1. Meja aktif dari table_token.
        $token = $input['table_token'] ?? null;
        $table = is_string($token) && $token !== ''
            ? DiningTable::where('qr_token', $token)->where('is_active', true)->first()
            : null;
        if (! $table) {
            throw new NotFoundHttpException('QR meja tidak valid. Silakan pesan lewat kasir.');
        }

        $deviceToken = $this->deviceToken($request);
        if ($deviceToken === null) {
            throw new BadRequestHttpException('Perangkat tidak dikenali. Muat ulang halaman lalu coba lagi.');
        }

        // 2. Validasi pelanggan & item. Harga dari menu_items.
        [$customer, $lines] = $this->orders->validateOrderInput($input);

        // 3. Rate limit per meja.
        $this->throttleTable($table);

        // 4-5. Simpan + QRIS.
        $order = $this->orders->create($customer + [
            'dining_table_id' => $table->id,
            'cashier_id' => null,
            'channel' => Order::CHANNEL_QR,
            'order_type' => Order::TYPE_DINE_IN,
            'device_token' => $deviceToken,
        ], $lines);

        return response()->json($order->toDetailArray(), 201);
    }

    /** GET /orders/{code} → OrderDetail. Di-poll tiap 3 detik. (FR-15, 16) */
    public function show(Request $request, string $code)
    {
        $order = $this->findForDevice($request, $code);
        $this->payments->expireDuePayments($order);

        return response()->json($order->toDetailArray());
    }

    /** POST /orders/{code}/payments → 201 (QR baru) / 200 (QR lama masih berlaku). (FR-17) */
    public function newPayment(Request $request, string $code)
    {
        $order = $this->findForDevice($request, $code);
        [$order, $created] = $this->orders->requestNewPayment($order);

        return response()->json($order->toDetailArray(), $created ? 201 : 200);
    }

    /** POST /orders/{code}/cancel → OrderDetail. (FR-14) */
    public function cancel(Request $request, string $code)
    {
        $order = $this->findForDevice($request, $code);

        return response()->json($this->orders->cancel($order)->toDetailArray());
    }

    /**
     * Order qr_meja hanya bisa dibuka dari perangkat yang membuatnya.
     * Perangkat lain mendapat 404 (bukan 403) supaya keberadaan order tidak bocor.
     */
    private function findForDevice(Request $request, string $code): Order
    {
        $order = Order::with(Order::DETAIL_RELATIONS)->where('order_code', $code)->first();
        $notFound = new NotFoundHttpException('Pesanan tidak ditemukan.');

        if (! $order) {
            throw $notFound;
        }

        if ($order->channel === Order::CHANNEL_QR) {
            $device = $this->deviceToken($request);
            if ($device === null || ! $order->device_token || ! hash_equals($order->device_token, $device)) {
                throw $notFound;
            }
        }

        return $order;
    }

    /** X-Device-Token: 32 karakter hex acak per browser. */
    private function deviceToken(Request $request): ?string
    {
        $token = (string) $request->header('X-Device-Token', '');

        return preg_match('/^[A-Za-z0-9]{32}$/', $token) ? $token : null;
    }

    /** Maksimal N order per meja per menit (default 5). */
    private function throttleTable(DiningTable $table): void
    {
        $limit = max(1, (int) config('payment.order_rate_limit', 5));
        $window = (int) floor(time() / 60);
        $key = "order-rate:table:{$table->id}:{$window}";

        Cache::add($key, 0, 120);
        $count = Cache::increment($key);

        if ($count > $limit) {
            $retryAfter = 60 - (time() % 60);
            throw new TooManyRequestsHttpException(
                $retryAfter,
                'Terlalu banyak pesanan dari meja ini. Coba lagi sebentar.'
            );
        }
    }
}
