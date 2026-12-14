<?php

/*
| Real-time chat between a customer and a provider goes through Pusher (https://pusher.com): set in .env
|
|     BROADCAST_CONNECTION=pusher
|     PUSHER_APP_ID=...   PUSHER_APP_KEY=...   PUSHER_APP_SECRET=...   PUSHER_APP_CLUSTER=eu
|
| and install the PHP library once:  composer require pusher/pusher-php-server
| With BROADCAST_CONNECTION=log (or null) nothing is sent to Pusher: the chat still works through its REST endpoints, the apps just do not get live updates.
*/
return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        'pusher' => [
            'driver' => 'pusher',
            'key' => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'app_id' => env('PUSHER_APP_ID'),
            'options' => [
                'cluster' => env('PUSHER_APP_CLUSTER', 'eu'),
                'host' => env('PUSHER_HOST') ?: 'api-'.env('PUSHER_APP_CLUSTER', 'eu').'.pusher.com',
                'port' => env('PUSHER_PORT', 443),
                'scheme' => env('PUSHER_SCHEME', 'https'),
                'encrypted' => true,
                'useTLS' => env('PUSHER_SCHEME', 'https') === 'https',
            ],
            'client_options' => [],
        ],

        'log' => ['driver' => 'log'],

        'null' => ['driver' => 'null'],

    ],

];
