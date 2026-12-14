<?php

return [
    'bank_code' => 'DCL',                 // código del nodo (se usa como nodo en auditoría y registros)
    'bank_name' => 'DistriClear',

    'participant_timeout' => (float) env('PARTICIPANT_TIMEOUT', 2),       // RF-06.3: 2 s al banco beneficiario
    'participant_connect_timeout' => (float) env('PARTICIPANT_CONNECT_TIMEOUT', 1),

    'limits' => ['min_amount' => '0.01', 'max_amount' => '10000.00'],      // RF-06.2

    'login' => ['max_attempts' => 5, 'lock_minutes' => 15],
    'lock_timeout' => '2s',
    'display_timezone' => 'America/Guayaquil',
    'business_timezone' => 'America/Guayaquil',

    // Participantes sembrados al iniciar (código => URL, secreto de servicio)
    'seed_participants' => [
        '0001' => ['name' => 'Banco A', 'url' => env('PARTICIPANT_0001_URL'), 'secret' => env('PARTICIPANT_0001_SECRET')],
        '0002' => ['name' => 'Banco B', 'url' => env('PARTICIPANT_0002_URL'), 'secret' => env('PARTICIPANT_0002_SECRET')],
    ],
];
