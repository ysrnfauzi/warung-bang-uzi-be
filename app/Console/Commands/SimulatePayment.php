<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payment\GatewayStatus;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Khusus development dengan PAYMENT_PROVIDER=mock: ubah status payment seolah-olah
 * gateway mengirim callback. Bukan endpoint HTTP (sesuai kontrak API).
 *
 *   php artisan payments:simulate MOCKABC123XYZ456 paid
 *   php artisan payments:simulate UZI261116-0001 failed     (pakai order_code → payment terakhir)
 */
class SimulatePayment extends Command
{
    protected $signature = 'payments:simulate {ref : provider_ref atau order_code} {status=paid : paid|failed|expired}';

    protected $description = '[DEV] Simulasikan callback gateway mock untuk sebuah payment';

    public function handle(PaymentService $payments): int
    {
        if (config('payment.provider') !== 'mock') {
            $this->error('Hanya tersedia saat PAYMENT_PROVIDER=mock. Gunakan simulator sandbox gateway.');

            return self::FAILURE;
        }

        $status = $this->argument('status');
        if (! in_array($status, [Payment::STATUS_PAID, Payment::STATUS_FAILED, Payment::STATUS_EXPIRED], true)) {
            $this->error('Status harus paid, failed, atau expired.');

            return self::FAILURE;
        }

        $ref = $this->argument('ref');
        $payment = Payment::where('provider_ref', $ref)->first()
            ?? Payment::whereHas('order', fn ($q) => $q->where('order_code', $ref))->orderByDesc('id')->first();

        if (! $payment || $payment->provider !== 'mock') {
            $this->error("Payment mock untuk [$ref] tidak ditemukan.");

            return self::FAILURE;
        }

        $changed = $payments->applyStatus($payment, new GatewayStatus(
            $status,
            (float) $payment->amount,
            $status === Payment::STATUS_PAID ? Carbon::now() : null,
            $payment->provider_ref
        ));

        $payment->refresh();
        $order = $payment->order()->first();
        $this->info(($changed ? 'Diproses' : 'Tidak ada perubahan (callback ganda?)')
            ." → payment {$payment->provider_ref}: {$payment->status}, order {$order->order_code}: {$order->status}");

        return self::SUCCESS;
    }
}
