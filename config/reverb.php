<?php

// The live chat server (php artisan reverb:start). What is not here comes from Reverb's own config.

return [
    'apps' => [
        'provider' => 'config',

        'apps' => [
            [
                'key' => env('REVERB_APP_KEY'),
                'secret' => env('REVERB_APP_SECRET'),
                'app_id' => env('REVERB_APP_ID'),
                'options' => [
                    'host' => env('REVERB_HOST', '127.0.0.1'),
                    'port' => env('REVERB_PORT', 8081),
                    'scheme' => env('REVERB_SCHEME', 'http'),
                    'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
                ],
                // Only pages of this site may connect
                'allowed_origins' => [parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'],
                'ping_interval' => 60,
                'activity_timeout' => 30,
                'max_message_size' => 10_000,
                // Browsers only listen
                'accept_client_events_from' => 'none',
            ],
        ],
    ],
];
