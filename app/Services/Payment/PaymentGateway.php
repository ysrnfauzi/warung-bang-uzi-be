<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Kontrak payment gateway QRIS dinamis (Midtrans, Xendit, DOKU, atau mock lokal).
 */
interface PaymentGateway
{
    /** Nama provider, disimpan di payments.provider. */
    public function name(): string;

    /**
     * Buat transaksi QRIS dinamis dengan nominal terkunci.
     *
     * @param  int  $attempt  percobaan bayar ke-n untuk order ini (1, 2, ...)
     *
     * @throws GatewayException
     */
    public function createQris(Order $order, int $attempt, int $amount, Carbon $expiresAt): GatewayCharge;

    /**
     * Tanya status transaksi ke gateway. Null bila gateway tidak bisa dihubungi
     * atau transaksi belum dikenal.
     */
    public function fetchStatus(Payment $payment): ?GatewayStatus;

    /** Batalkan/kedaluwarsakan transaksi di gateway (best effort). */
    public function cancel(Payment $payment): void;

    /** Verifikasi signature webhook. */
    public function verifyCallback(Request $request, array $payload): bool;

    /** Ambil provider_ref dari payload webhook (boleh null bila tidak ada). */
    public function callbackReference(array $payload): ?string;

    /** Terjemahkan payload webhook ke status ternormalisasi. */
    public function parseCallback(array $payload): GatewayStatus;

    /** Status HTTP untuk webhook dengan signature tidak valid. */
    public function invalidSignatureStatus(): int;
}
