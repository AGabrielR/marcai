<?php

return [
    'enabled' => filled(env('VAPID_PUBLIC_KEY')) && filled(env('VAPID_PRIVATE_KEY')),

    'subject' => env('VAPID_SUBJECT', env('APP_URL', 'https://marcaionline.com.br')),

    'public_key' => env('VAPID_PUBLIC_KEY'),

    'private_key' => env('VAPID_PRIVATE_KEY'),

    'ttl' => (int) env('VAPID_TTL', 1800),
];
