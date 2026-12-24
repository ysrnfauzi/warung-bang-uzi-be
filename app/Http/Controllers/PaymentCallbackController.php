<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\Request;

/** Webhook dari payment gateway: POST /payments/callback/{provider}. */
class PaymentCallbackController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function handle(Request $request, string $provider)
    {
        [$status, $body] = $this->payments->handleCallback($provider, $request);

        return response()->json($body, $status);
    }
}
