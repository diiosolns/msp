<?php
return [
    'sms' => [
        // Configure your trusted gateway's HTTPS JSON endpoint; adapt payload mapping if required.
        'provider' => env('SMS_PROVIDER_NAME', 'sms-http'),
        'url' => env('SMS_PROVIDER_URL', ''),
        'token' => env('SMS_PROVIDER_TOKEN', ''),
        'webhook_secret' => env('SMS_WEBHOOK_SECRET', ''),
    ],
];
