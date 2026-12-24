<?php

return [
    'name' => env('APP_NAME', 'Warung Bang Uzi'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),

    // Semua timestamp disimpan dalam UTC.
    'timezone' => 'UTC',

    // Zona waktu untuk logika "hari ini", tanggal di order_code, dan filter ?date=.
    'business_timezone' => env('BUSINESS_TIMEZONE', 'Asia/Jakarta'),

    'locale' => 'id',
    'fallback_locale' => 'en',

    'key' => env('APP_KEY'),
    'cipher' => 'AES-256-CBC',
];
