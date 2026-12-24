<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Gateway lokal untuk development tanpa kredensial payment gateway.
 *
 * - Membuat string QRIS dinamis berformat EMVCo (dengan CRC) supaya frontend bisa merender QR.
 * - Tidak pernah menerima uang sungguhan. Status hanya berubah lewat:
 *     a) webhook POST /api/payments/callback/mock dengan header X-Callback-Token = MOCK_CALLBACK_TOKEN
 *        body: { "provider_ref": "...", "status": "paid|failed|expired", "amount": 82000 }
 *     b) perintah CLI: php artisan payments:simulate {provider_ref} {status}
 * - JANGAN dipakai di production.
 */
class MockGateway implements PaymentGateway
{
    public function __construct(private array $config)
    {
    }

    public function name(): string
    {
        return 'mock';
    }

    public function createQris(Order $order, int $attempt, int $amount, Carbon $expiresAt): GatewayCharge
    {
        $ref = 'MOCK'.strtoupper(Str::random(12));

        return new GatewayCharge(
            $ref,
            $this->buildQrisString($ref, $amount),
            null,
            $expiresAt,
            ['provider' => 'mock', 'reference' => $ref, 'order_code' => $order->order_code, 'attempt' => $attempt]
        );
    }

    public function fetchStatus(Payment $payment): ?GatewayStatus
    {
        // Mock tidak punya status di luar database. Kedaluwarsa ditangani job rekonsiliasi.
        return new GatewayStatus(Payment::STATUS_PENDING, (float) $payment->amount, null, $payment->provider_ref);
    }

    public function cancel(Payment $payment): void
    {
        // Tidak ada yang perlu dibatalkan.
    }

    public function verifyCallback(Request $request, array $payload): bool
    {
        $expected = (string) ($this->config['callback_token'] ?? '');
        $given = (string) $request->header('X-Callback-Token', '');

        return $expected !== '' && hash_equals($expected, $given);
    }

    public function callbackReference(array $payload): ?string
    {
        return isset($payload['provider_ref']) ? (string) $payload['provider_ref'] : null;
    }

    public function parseCallback(array $payload): GatewayStatus
    {
        $status = $payload['status'] ?? null;
        $allowed = [Payment::STATUS_PAID, Payment::STATUS_FAILED, Payment::STATUS_EXPIRED, Payment::STATUS_PENDING];

        return new GatewayStatus(
            in_array($status, $allowed, true) ? $status : null,
            isset($payload['amount']) ? (float) $payload['amount'] : null,
            $status === Payment::STATUS_PAID ? Carbon::now() : null,
            $this->callbackReference($payload)
        );
    }

    public function invalidSignatureStatus(): int
    {
        return 403;
    }

    /** String QRIS dinamis (Point of Initiation 12) dengan nominal dan CRC16-CCITT. */
    private function buildQrisString(string $ref, int $amount): string
    {
        $tlv = fn (string $id, string $value) => $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;

        $merchantAccount = $tlv('00', 'ID.CO.QRIS.WWW')
            .$tlv('01', '936000000000000000')
            .$tlv('02', 'WBU'.substr($ref, 4, 12))
            .$tlv('03', 'UMI');

        $payload = $tlv('00', '01')
            .$tlv('01', '12')
            .$tlv('26', $merchantAccount)
            .$tlv('52', '5812')
            .$tlv('53', '360')
            .$tlv('54', (string) $amount)
            .$tlv('58', 'ID')
            .$tlv('59', substr($this->config['merchant_name'] ?? 'WARUNG BANG UZI', 0, 25))
            .$tlv('60', substr($this->config['merchant_city'] ?? 'JAKARTA', 0, 15))
            .$tlv('62', $tlv('05', $ref))
            .'6304';

        return $payload.self::crc16($payload);
    }

    private static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
