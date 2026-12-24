<?php

namespace App\Services\Payment;

use RuntimeException;

/** Gateway gagal membuat transaksi atau tidak bisa dihubungi. */
class GatewayException extends RuntimeException
{
}
