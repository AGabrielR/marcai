<?php

return [
    'online' => (bool) env('ONLINE_PAYMENTS', false),
    'payer_email' => env('ONLINE_PAYMENTS_PAYER_EMAIL', 'pagador@marcaionline.com.br'),
    'mercadopago' => [
        'base_url' => env('MERCADOPAGO_BASE_URL', 'https://api.mercadopago.com'),
    ],
];
