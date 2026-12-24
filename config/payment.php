<?php

return [
    // mock | midtrans
    'provider' => env('PAYMENT_PROVIDER', 'mock'),

    // Batas waktu QRIS (pertanyaan terbuka untuk owner, default 15 menit).
    'qris_ttl_minutes' => (int) env('QRIS_TTL_MINUTES', 15),

    // Pajak/biaya (PB1/service). 0 sampai ada keputusan owner. Contoh 0.10 untuk 10%.
    'tax_rate' => (float) env('TAX_RATE', 0),

    // Maksimal order QR per meja per menit.
    'order_rate_limit' => (int) env('ORDER_RATE_LIMIT_PER_MINUTE', 5),

    'mock' => [
        'callback_token' => env('MOCK_CALLBACK_TOKEN'),
        'merchant_name' => 'WARUNG BANG UZI',
        'merchant_city' => 'JAKARTA',
    ],

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        'acquirer' => env('MIDTRANS_QRIS_ACQUIRER', 'gopay'),
    ],
];
