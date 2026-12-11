<?php

return [
    'enabled' => filter_var(env('SUBSCRIPTIONS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'gate_enforced' => filter_var(env('SUBSCRIPTIONS_GATE_ENFORCED', false), FILTER_VALIDATE_BOOLEAN),
    'payment_driver' => env('PAYMENT_DRIVER', 'placeholder'),
    'ingest_secret' => env('INGEST_API_SECRET', ''),
    'rapid_gateway' => [
        'base_url' => env('RG_BASE_URL', ''),
        'secret_key' => env('RG_SECRET_KEY', ''),
        'webhook_secret' => env('RG_WEBHOOK_SECRET', ''),
        'return_url' => env('RG_RETURN_URL', ''),
        'webhook_url' => env('RG_WEBHOOK_URL', ''),
    ],
];
