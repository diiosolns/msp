<?php

// Phase 8: times (in config('app.timezone')) of the daily institution tasks registered in routes/console.php.
return [
    'daily_at' => env('MF_SCHEDULE_OVERDUE_AT', '01:10'),
    'penalties_at' => env('MF_SCHEDULE_PENALTIES_AT', '01:40'),
    'accrual_at' => env('MF_SCHEDULE_ACCRUAL_AT', '02:10'),
    // A message left "processing" longer than this was claimed by a worker that died; see communications:dispatch.
    'stale_processing_minutes' => (int) env('MF_NOTIFY_STALE_MINUTES', 15),
];
