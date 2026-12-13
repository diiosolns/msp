<?php

// Phase 8: times (in config('app.timezone')) of the daily institution tasks registered in routes/console.php.
// The host cron runs `schedule:run` every 5 minutes (cPanel's shortest interval), and a task only fires when its minute
// is due at that run. A time such as 01:12 would therefore never run, so each time is floored to a 5-minute boundary.
$fiveMinute = static function (string $time): string {
    if (! preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $m)) {
        return $time; // left as given, so Laravel reports the bad value
    }

    return sprintf('%02d:%02d', (int) $m[1], intdiv((int) $m[2], 5) * 5);
};

return [
    'daily_at' => $fiveMinute((string) env('MF_SCHEDULE_OVERDUE_AT', '01:10')),
    'penalties_at' => $fiveMinute((string) env('MF_SCHEDULE_PENALTIES_AT', '01:40')),
    'accrual_at' => $fiveMinute((string) env('MF_SCHEDULE_ACCRUAL_AT', '02:10')),
    // A message left "processing" longer than this was claimed by a worker that died; see communications:dispatch.
    'stale_processing_minutes' => (int) env('MF_NOTIFY_STALE_MINUTES', 15),
];
