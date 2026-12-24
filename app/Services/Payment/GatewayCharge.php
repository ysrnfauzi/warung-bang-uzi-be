<?php

namespace App\Services\Payment;

use Carbon\Carbon;

/** Hasil pembuatan transaksi QRIS di gateway. */
class GatewayCharge
{
    public function __construct(
        public string $providerRef,
        public string $qrString,
        public ?string $qrUrl,
        public Carbon $expiresAt,
        public array $raw = []
    ) {
    }
}
