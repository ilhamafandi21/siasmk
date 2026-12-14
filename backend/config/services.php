<?php

return [
    'payments' => [
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),
        'default_provider' => env('PAYMENT_DEFAULT_PROVIDER', 'manual'),
    ],
    'whatsapp' => [
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
    ],
    'object_storage' => [
        'driver' => env('OBJECT_STORAGE_DRIVER', 'local'),
        'endpoint' => env('OBJECT_STORAGE_ENDPOINT'),
        'bucket' => env('OBJECT_STORAGE_BUCKET'),
        'region' => env('OBJECT_STORAGE_REGION'),
        'access_key' => env('OBJECT_STORAGE_ACCESS_KEY'),
        'secret_key' => env('OBJECT_STORAGE_SECRET_KEY'),
    ],
];
