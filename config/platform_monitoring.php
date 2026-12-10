<?php
return [
    // Deliberately false: enable only after security review. Even when enabled, log messages are not shown.
    'show_redacted_logs' => env('PLATFORM_MONITORING_LOG_METADATA', false),
];
