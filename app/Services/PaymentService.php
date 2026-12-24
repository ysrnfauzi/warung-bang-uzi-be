<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentCallback;
use App\Providers\AppServiceProvider;
use App\Services\Payment\GatewayException;
use App\Services\Payment\GatewayStatus;
use App\Services\Payment\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Semua perubahan status payment lewat sini: webhook, cek status kasir, job rekonsiliasi,
 * dan kedaluwarsa saat polling. Logikanya satu sehingga hasilnya idempoten.
 */
class PaymentService
{
    public function __construct(private PaymentGateway $gateway)
    {
    }

    public function gateway(): PaymentGateway
    {
        return $this->gateway;
    }

    /**
     * Buat QRIS dinamis baru untuk order. amount = orders.total (harga tidak dihitung ulang).
     *
     * @throws HttpException 502 bila gateway gagal
     */
    public function createPayment(Order $order): Payment
    {
        $amount = (int) round((float) $order->total);
        $expiresAt = Carbon::now()->addMinutes(max(1, (int) config('payment.qris_ttl_minutes', 15)));
        $attempt = $order->payments()->count() + 1;

        try {
            $charge = $this->gateway->createQris($order, $attempt, $amount, $expiresAt);
        } catch (GatewayException $e) {
            Log::error('Gagal membuat QRIS', ['order' => $order->order_code, 'error' => $e->getMessage()]);
            throw new HttpException(502, 'Gagal membuat QRIS. Coba lagi sebentar.');
        }

        $payment = $order->payments()->create([
            'method' => 'qris',
            'provider' => $this->gateway->name(),
            'provider_ref' => $charge->providerRef,
            'qr_string' => $charge->qrString,
            'qr_url' => $charge->qrUrl,
            'amount' => $amount,
            'status' => Payment::STATUS_PENDING,
            'expires_at' => $charge->expiresAt,
            'raw_response' => $charge->raw,
        ]);

        $order->unsetRelation('latestPayment');
        $order->unsetRelation('payments');

        return $payment;
    }

    /**
     * Tandai kedaluwarsa payment pending milik order yang sudah lewat expires_at.
     * Dipanggil sebelum menjawab GET order supaya layar langsung pindah ke "Kedaluwarsa".
     */
    public function expireDuePayments(Order $order): void
    {
        $due = $order->payments()
            ->where('status', Payment::STATUS_PENDING)
            ->where('expires_at', '<', Carbon::now())
            ->get();

        foreach ($due as $payment) {
            $this->applyStatus($payment, new GatewayStatus(Payment::STATUS_EXPIRED));
        }

        if ($due->isNotEmpty()) {
            $order->refresh();
            $order->unsetRelation('latestPayment');
        }
    }

    /**
     * Tanya status payment ke gateway sekarang lalu proses seperti webhook.
     * Bila gateway masih pending tapi sudah lewat batas waktu, tandai kedaluwarsa.
     */
    public function syncWithGateway(Payment $payment): bool
    {
        $changed = false;
        $status = $this->gateway->name() === $payment->provider ? $this->gateway->fetchStatus($payment) : null;

        if ($status && $status->status && $status->status !== Payment::STATUS_PENDING) {
            $changed = $this->applyStatus($payment, $status);
        }

        $payment->refresh();
        if ($payment->isPending() && $payment->isPastExpiry()) {
            $changed = $this->applyStatus($payment, new GatewayStatus(Payment::STATUS_EXPIRED)) || $changed;
        }

        return $changed;
    }

    /**
     * Terapkan status dari gateway ke payment & order, dalam satu transaksi dengan row lock.
     * Mengembalikan true bila ada perubahan (false = callback ganda / tidak relevan).
     */
    public function applyStatus(Payment $payment, GatewayStatus $result, ?int $changedBy = null): bool
    {
        $toCancel = [];

        $changed = DB::transaction(function () use ($payment, $result, $changedBy, &$toCancel) {
            /** @var Payment $locked */
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            /** @var Order $order */
            $order = Order::whereKey($locked->order_id)->lockForUpdate()->first();
            $now = Carbon::now();

            switch ($result->status) {
                case Payment::STATUS_PAID:
                    // Bayar yang datang terlambat (setelah ditandai kedaluwarsa lokal) tetap diakui
                    // karena uang sudah diterima. paid & refunded bersifat final.
                    if (in_array($locked->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
                        return false;
                    }
                    if ($result->amount !== null && abs($result->amount - (float) $locked->amount) > 0.009) {
                        Log::warning('Nominal callback tidak cocok', [
                            'provider_ref' => $locked->provider_ref,
                            'expected' => $locked->amount,
                            'received' => $result->amount,
                        ]);

                        return false;
                    }

                    $locked->status = Payment::STATUS_PAID;
                    $locked->paid_at = $result->paidAt ?: $now;
                    $locked->save();

                    if (in_array($order->status, [Order::STATUS_WAITING, Order::STATUS_EXPIRED, Order::STATUS_CANCELLED], true)) {
                        $order->paid_at = $locked->paid_at;
                        $order->transitionTo(Order::STATUS_PAID, $changedBy);
                    }

                    // Hanya satu payment boleh lunas: QRIS lain yang masih pending dimatikan.
                    $others = Payment::where('order_id', $order->id)
                        ->where('id', '!=', $locked->id)
                        ->where('status', Payment::STATUS_PENDING)
                        ->lockForUpdate()
                        ->get();
                    foreach ($others as $other) {
                        $other->update(['status' => Payment::STATUS_EXPIRED]);
                        $toCancel[] = $other;
                    }

                    return true;

                case Payment::STATUS_FAILED:
                    if (! $locked->isPending()) {
                        return false;
                    }
                    // Order tetap menunggu_pembayaran; pengunjung bisa "Coba bayar lagi".
                    $locked->update(['status' => Payment::STATUS_FAILED]);

                    return true;

                case Payment::STATUS_EXPIRED:
                    if (! $locked->isPending()) {
                        return false;
                    }
                    $locked->update(['status' => Payment::STATUS_EXPIRED]);

                    $stillPending = Payment::where('order_id', $order->id)
                        ->where('status', Payment::STATUS_PENDING)
                        ->where('expires_at', '>', $now)
                        ->exists();
                    if ($order->status === Order::STATUS_WAITING && ! $stillPending) {
                        $order->transitionTo(Order::STATUS_EXPIRED, $changedBy);
                    }

                    return true;

                case Payment::STATUS_REFUNDED:
                    if ($locked->status !== Payment::STATUS_PAID) {
                        return false;
                    }
                    $locked->update(['status' => Payment::STATUS_REFUNDED]);

                    return true;

                default:
                    return false;
            }
        });

        foreach ($toCancel as $other) {
            $this->cancelAtGateway($other);
        }

        return $changed;
    }

    /** Batalkan payment pending (lokal → expired, dan di gateway bila didukung). */
    public function cancelPendingPayments(Order $order): void
    {
        $pending = $order->payments()->where('status', Payment::STATUS_PENDING)->get();
        foreach ($pending as $payment) {
            $payment->update(['status' => Payment::STATUS_EXPIRED]);
            $this->cancelAtGateway($payment);
        }
        $order->unsetRelation('latestPayment');
    }

    private function cancelAtGateway(Payment $payment): void
    {
        if ($payment->provider !== $this->gateway->name()) {
            return;
        }
        try {
            $this->gateway->cancel($payment);
        } catch (\Throwable $e) {
            Log::warning('Gagal membatalkan QRIS di gateway', ['ref' => $payment->provider_ref, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Proses webhook gateway.
     * 1. Simpan payload mentah dulu. 2. Verifikasi signature. 3. Cari payment (provider_ref).
     * 4-5. Terapkan status (idempoten). 6. processed = 1 bila mengubah status.
     *
     * @return array{0:int,1:array} [status HTTP, body]
     */
    public function handleCallback(string $provider, Request $request): array
    {
        if ($provider !== config('payment.provider')) {
            throw new NotFoundHttpException();
        }

        try {
            $gateway = $provider === $this->gateway->name() ? $this->gateway : AppServiceProvider::makeGateway($provider);
        } catch (InvalidArgumentException $e) {
            throw new NotFoundHttpException();
        }

        $payload = $request->json()->all() ?: $request->all();
        $ref = $gateway->callbackReference($payload);

        $log = PaymentCallback::create([
            'provider' => $provider,
            'provider_ref' => $ref,
            'payload' => $payload ?: new \stdClass(),
            'signature_valid' => false,
            'processed' => false,
        ]);

        if (! $gateway->verifyCallback($request, $payload)) {
            return [$gateway->invalidSignatureStatus(), ['message' => 'Signature tidak valid.']];
        }

        $log->signature_valid = true;

        $payment = $ref ? Payment::where('provider', $provider)->where('provider_ref', $ref)->first() : null;
        if (! $payment) {
            $log->save();

            return [200, ['message' => 'Transaksi tidak dikenali.']];
        }

        $log->payment_id = $payment->id;
        $log->processed = $this->applyStatus($payment, $gateway->parseCallback($payload));
        $log->save();

        return [200, ['message' => 'OK']];
    }

    /**
     * Rekonsiliasi (tiap menit): tanya gateway untuk payment pending > 1 menit,
     * lalu tandai kedaluwarsa yang sudah lewat expires_at.
     *
     * @return array{checked:int,changed:int}
     */
    public function reconcile(): array
    {
        $checked = 0;
        $changed = 0;

        Payment::where('status', Payment::STATUS_PENDING)
            ->where('created_at', '<', Carbon::now()->subMinute())
            ->orderBy('id')
            ->chunkById(100, function ($payments) use (&$checked, &$changed) {
                foreach ($payments as $payment) {
                    $checked++;
                    if ($this->syncWithGateway($payment)) {
                        $changed++;
                    }
                }
            });

        // Pending yang dibuat < 1 menit lalu tapi sudah lewat batas waktu (mis. TTL sangat pendek).
        $changed += $this->expireOverdue();

        return ['checked' => $checked, 'changed' => $changed];
    }

    /**
     * Tandai kedaluwarsa semua payment pending yang sudah lewat expires_at (tanpa memanggil gateway).
     * Pembayaran yang ternyata lunas tetap diakui bila callback/cek status datang belakangan.
     */
    public function expireOverdue(): int
    {
        $changed = 0;

        Payment::where('status', Payment::STATUS_PENDING)
            ->where('expires_at', '<', Carbon::now())
            ->get()
            ->each(function (Payment $payment) use (&$changed) {
                if ($this->applyStatus($payment, new GatewayStatus(Payment::STATUS_EXPIRED))) {
                    $changed++;
                }
            });

        return $changed;
    }
}
