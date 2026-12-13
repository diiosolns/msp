<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Phase 8: scheduled tasks (host cron runs `php artisan schedule:run` every 5 minutes: cPanel's shortest interval)
|--------------------------------------------------------------------------
| withoutOverlapping(): a run that is still going (slow SMTP/SMS provider, large institution) is never started
| twice; the lock expires after the given minutes so a killed process cannot block the task for ever.
| The institution tasks run for every active institution under the system identity (decision D-41), holding only
| the codes each task needs, through the same services, checks and audit as the screen buttons.
| Every task fires on a minute divisible by 5, so a host cron every 5 minutes never skips one: notification dispatch runs every
| five minutes with five times the former per-minute batch, and the daily times are floored to 5 minutes in
| config/scheduler.php. SchedulerCommunicationsTest checks this for every registered task.
*/

Schedule::command('communications:dispatch --limit=500')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground()
    ->name('communications:dispatch');
Schedule::command('loans:refresh-overdue')->dailyAt(config('scheduler.daily_at', '01:10'))->withoutOverlapping(120)
    ->name('loans:refresh-overdue');
Schedule::command('loans:assess-penalties')->dailyAt(config('scheduler.penalties_at', '01:40'))->withoutOverlapping(120)
    ->name('loans:assess-penalties');
Schedule::command('savings:accrue-interest')->dailyAt(config('scheduler.accrual_at', '02:10'))->withoutOverlapping(180)
    ->name('savings:accrue-interest');
