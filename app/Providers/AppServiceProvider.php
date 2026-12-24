<?php

namespace App\Providers;

use App\Services\Payment\MidtransGateway;
use App\Services\Payment\MockGateway;
use App\Services\Payment\PaymentGateway;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Gateway aktif ditentukan PAYMENT_PROVIDER.
        $this->app->singleton(PaymentGateway::class, function ($app) {
            return static::makeGateway(config('payment.provider'));
        });
    }

    /**
     * Buat gateway berdasarkan nama provider (dipakai juga untuk webhook /payments/callback/{provider}).
     */
    public static function makeGateway(string $provider): PaymentGateway
    {
        switch ($provider) {
            case 'mock':
                return new MockGateway(config('payment.mock'));
            case 'midtrans':
                return new MidtransGateway(config('payment.midtrans'));
            default:
                throw new InvalidArgumentException("Payment provider [$provider] tidak dikenal.");
        }
    }
}
