<?php

return [
    'currency' => env('WHOLESALE_CURRENCY', 'EUR'),

    // Orders waiting for credit approval longer than this are cancelled and their stock freed.
    'hold_hours' => (int) env('WHOLESALE_HOLD_HOURS', 48),

    // Report cache: fresh for the first value, served stale while refreshing until the second.
    'report_ttl' => [(int) env('REPORT_TTL_FRESH', 60), (int) env('REPORT_TTL_STALE', 600)],

    'rate' => [
        'api' => (int) env('RATE_API_PER_MINUTE', 600),
        'orders' => (int) env('RATE_ORDERS_PER_MINUTE', 120),
    ],

    'demo' => [
        'password' => env('DEMO_PASSWORD'),
        'products' => (int) env('DEMO_PRODUCTS', 250),
        'customers' => (int) env('DEMO_CUSTOMERS', 40),
    ],

    'seller' => [
        'name' => env('SELLER_NAME', 'Demo Wholesale GmbH'),
        'address' => env('SELLER_ADDRESS', "Lagerstrasse 12\n20457 Hamburg\nGermany"),
        'vat' => env('SELLER_VAT', 'DE000000000'),
        'iban' => env('SELLER_IBAN', 'DE00 0000 0000 0000 0000 00'),
    ],
];
