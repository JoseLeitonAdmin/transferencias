<?php

return [
    'bank_code' => env('BANK_CODE', '0001'),
    'bank_name' => env('BANK_NAME', 'Banco'),

    // Entidades participantes de la cámara (RN-04, RF-04.1)
    'participants' => array_values(array_filter(explode(',', (string) env('CLEARING_PARTICIPANTS', '0001,0002')))),

    'clearing' => [
        'url' => env('CLEARING_URL', 'http://clearing-app'),
        'timeout' => (float) env('CLEARING_TIMEOUT', 3),        // RF-05.5: total 3 s
        'connect_timeout' => (float) env('CLEARING_CONNECT_TIMEOUT', 1),  // RF-05.5: conexión 1 s
        'secret' => env('CLEARING_SHARED_SECRET'),
        'code' => 'DCL',
    ],

    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'ttl' => 900, // 15 min
    ],

    'limits' => ['min_amount' => '0.01', 'max_amount' => '10000.00'],

    'login' => ['max_attempts' => 5, 'lock_minutes' => 15],

    'lock_timeout' => '2s',
    'display_timezone' => 'America/Guayaquil',

    // Valores que el navegador usa para conectarse a Reverb
    'reverb_public' => [
        'host' => env('REVERB_PUBLIC_HOST', 'localhost'),
        'port' => (int) env('REVERB_PUBLIC_PORT', 8081),
        'key' => env('REVERB_APP_KEY'),
    ],
];
