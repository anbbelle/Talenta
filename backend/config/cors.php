<?php

// Frontend terpisah memanggil API dengan token Bearer, jadi tanpa cookie (supports_credentials=false).
// Ganti allowed_origins dengan alamat frontend Anda saat dipublikasikan.
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => explode(',', env('CORS_ORIGINS', '*')),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 0,
    'supports_credentials' => false,
];
