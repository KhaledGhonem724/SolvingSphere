<?php

// The other connections come from Laravel's own broadcasting config

return [
    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST', '127.0.0.1'),
                'port' => env('REVERB_PORT', 8081),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
            'client_options' => ['connect_timeout' => 1, 'timeout' => 3],

            // What browsers connect to. Without a host they use the one of the page.
            'public' => [
                'host' => env('REVERB_PUBLIC_HOST'),
                'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 8081)),
                'tls' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'http')) === 'https',
            ],
        ],
    ],
];
