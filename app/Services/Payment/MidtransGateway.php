<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * QRIS dinamis lewat Midtrans Core API.
 *
 * provider_ref = Midtrans order_id = "{order_code}-{attempt}", unik untuk tiap percobaan bayar.
 * Signature webhook: sha512(order_id + status_code + gross_amount + server_key).
 */
class MidtransGateway implements PaymentGateway
{
    private Client $http;

    public function __construct(private array $config)
    {
        $this->http = new Client([
            'base_uri' => $config['is_production']
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com',
            'timeout' => 15,
            'http_errors' => false,
            'auth' => [(string) $config['server_key'], ''],
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ]);
    }

    public function name(): string
    {
        return 'midtrans';
    }

    public function createQris(Order $order, int $attempt, int $amount, Carbon $expiresAt): GatewayCharge
    {
        if (empty($this->config['server_key'])) {
            throw new GatewayException('MIDTRANS_SERVER_KEY belum diisi.');
        }

        $ref = $order->order_code.'-'.$attempt;
        $minutes = max(1, (int) round(Carbon::now()->diffInSeconds($expiresAt, false) / 60));

        $body = [
            'payment_type' => 'qris',
            'transaction_details' => ['order_id' => $ref, 'gross_amount' => $amount],
            'qris' => ['acquirer' => $this->config['acquirer'] ?? 'gopay'],
            'customer_details' => ['first_name' => $order->customer_name, 'phone' => $order->customer_phone],
            'custom_expiry' => ['expiry_duration' => $minutes, 'unit' => 'minute'],
        ];

        $data = $this->request('POST', '/v2/charge', $body);

        if (! $data || ! in_array((string) ($data['status_code'] ?? ''), ['200', '201'], true) || empty($data['qr_string'])) {
            Log::warning('Midtrans charge gagal', ['ref' => $ref, 'response' => $data]);
            throw new GatewayException('Midtrans gagal membuat QRIS.');
        }

        $qrUrl = null;
        foreach ($data['actions'] ?? [] as $action) {
            if (($action['name'] ?? '') === 'generate-qr-code') {
                $qrUrl = $action['url'] ?? null;
            }
        }

        // expiry_time Midtrans dalam WIB (GMT+7).
        $gatewayExpiry = ! empty($data['expiry_time'])
            ? Carbon::parse($data['expiry_time'], 'Asia/Jakarta')->utc()
            : $expiresAt;

        return new GatewayCharge($ref, $data['qr_string'], $qrUrl, $gatewayExpiry, $data);
    }

    public function fetchStatus(Payment $payment): ?GatewayStatus
    {
        $data = $this->request('GET', '/v2/'.rawurlencode($payment->provider_ref).'/status');

        if (! $data || ! isset($data['transaction_status'])) {
            return null;
        }

        return $this->toStatus($data);
    }

    public function cancel(Payment $payment): void
    {
        $this->request('POST', '/v2/'.rawurlencode($payment->provider_ref).'/expire');
    }

    public function verifyCallback(Request $request, array $payload): bool
    {
        $serverKey = (string) ($this->config['server_key'] ?? '');
        if ($serverKey === '' || empty($payload['signature_key'])) {
            return false;
        }

        $expected = hash('sha512',
            ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$serverKey
        );

        return hash_equals($expected, (string) $payload['signature_key']);
    }

    public function callbackReference(array $payload): ?string
    {
        return isset($payload['order_id']) ? (string) $payload['order_id'] : null;
    }

    public function parseCallback(array $payload): GatewayStatus
    {
        return $this->toStatus($payload);
    }

    public function invalidSignatureStatus(): int
    {
        return 403;
    }

    private function toStatus(array $data): GatewayStatus
    {
        $txStatus = $data['transaction_status'] ?? null;
        $fraud = $data['fraud_status'] ?? 'accept';

        switch ($txStatus) {
            case 'settlement':
                $status = Payment::STATUS_PAID;
                break;
            case 'capture':
                $status = $fraud === 'accept' ? Payment::STATUS_PAID : Payment::STATUS_PENDING;
                break;
            case 'pending':
                $status = Payment::STATUS_PENDING;
                break;
            case 'deny':
            case 'failure':
                $status = Payment::STATUS_FAILED;
                break;
            case 'expire':
            case 'cancel':
                $status = Payment::STATUS_EXPIRED;
                break;
            case 'refund':
            case 'partial_refund':
                $status = Payment::STATUS_REFUNDED;
                break;
            default:
                $status = null;
        }

        $paidAt = null;
        if ($status === Payment::STATUS_PAID) {
            $time = $data['settlement_time'] ?? $data['transaction_time'] ?? null;
            $paidAt = $time ? Carbon::parse($time, 'Asia/Jakarta')->utc() : Carbon::now();
        }

        return new GatewayStatus(
            $status,
            isset($data['gross_amount']) ? (float) $data['gross_amount'] : null,
            $paidAt,
            $this->callbackReference($data)
        );
    }

    private function request(string $method, string $uri, ?array $body = null): ?array
    {
        try {
            $options = $body !== null ? ['json' => $body] : [];
            $response = $this->http->request($method, $uri, $options);
            $decoded = json_decode((string) $response->getBody(), true);

            return is_array($decoded) ? $decoded : null;
        } catch (GuzzleException $e) {
            Log::warning('Midtrans tidak bisa dihubungi', ['uri' => $uri, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
