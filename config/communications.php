<?php
return [
    'sms' => [
        // Configure your trusted gateway's HTTPS JSON endpoint; adapt payload mapping if required.
        'provider' => env('SMS_PROVIDER_NAME', 'sms-http'),
        'url' => env('SMS_PROVIDER_URL', ''),
        'token' => env('SMS_PROVIDER_TOKEN', ''),
        'webhook_secret' => env('SMS_WEBHOOK_SECRET', ''),
    ],
    // Phase 8: automatic retries only when the provider certainly did not accept the message (connection refused or
    // not resolved, HTTP 429/5xx). Timeouts and unknown outcomes are never retried automatically.
    'retry' => [
        'max_attempts' => (int) env('MF_NOTIFY_MAX_ATTEMPTS', 3),
        'backoff_minutes' => [5, 15, 60],
    ],
];
