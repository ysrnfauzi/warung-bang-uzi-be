<?php

return [
    // Daftar origin yang diizinkan, dipisah koma. Kosong = header CORS tidak dikirim
    // (development memakai proxy Vite sehingga tidak butuh CORS).
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
    ))),
    'allowed_methods' => 'GET, POST, PATCH, DELETE, OPTIONS',
    'allowed_headers' => 'Authorization, Content-Type, Accept, X-Device-Token',
    'max_age' => 86400,
];
