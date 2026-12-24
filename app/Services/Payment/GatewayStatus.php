<?php

namespace App\Services\Payment;

use Carbon\Carbon;

/**
 * Status transaksi dari gateway, sudah dinormalisasi ke payments.status:
 * pending | paid | failed | expired | refunded. Null = status yang tidak perlu diproses.
 */
class GatewayStatus
{
    public function __construct(
        public ?string $status,
        public ?float $amount = null,
        public ?Carbon $paidAt = null,
        public ?string $providerRef = null
    ) {
    }
}
