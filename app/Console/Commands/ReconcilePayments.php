<?php

namespace App\Console\Commands;

use App\Services\PaymentService;
use Illuminate\Console\Command;

/**
 * Job rekonsiliasi (dijadwalkan tiap 1 menit):
 * - payment pending > 1 menit → tanya status ke gateway, proses seperti webhook
 * - payment pending yang lewat expires_at → expired, order → kedaluwarsa
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Cek status payment pending ke gateway dan tandai QRIS yang kedaluwarsa';

    public function handle(PaymentService $payments): int
    {
        $result = $payments->reconcile();
        $this->info("Dicek: {$result['checked']}, berubah: {$result['changed']}");

        return self::SUCCESS;
    }
}
