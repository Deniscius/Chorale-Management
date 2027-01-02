<?php

return [
    'enabled' => env('TENANCY_ENABLED', true),
    'registration' => env('TENANT_REGISTRATION_ENABLED', true),
    // Un mois payé à la fois, sur la page de paiement SasPay.
    'saspay' => [
        'api_key' => env('SASPAY_API_KEY'),
        'sandbox' => env('SASPAY_SANDBOX', false),
    ],
    'chariow' => [
        'payment_url' => env('CHARIOW_PAYMENT_URL'),
        'api_key' => env('CHARIOW_API_KEY'),
        'product_id' => env('CHARIOW_PRODUCT_ID'),
    ],
];
