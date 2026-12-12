<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Phase 8: scheduled tasks (host cron runs `php artisan schedule:run` every minute)
|--------------------------------------------------------------------------
| withoutOverlapping(): a run that is still going (slow SMTP/SMS provider, large institution) is never started
| twice; the lock expires after the given minutes so a killed process cannot block the task for ever.
| The institution tasks only act for institutions that opted in (settings scheduler.*) and run as the staff member
| each institution named, through the same services, permissions and audit as the screen buttons.
*/

Schedule::command('communications:dispatch --limit=100')->everyMinute()->withoutOverlapping(10)->runInBackground()
    ->name('communications:dispatch');
Schedule::command('loans:refresh-overdue')->dailyAt(config('scheduler.daily_at', '01:10'))->withoutOverlapping(120)
    ->name('loans:refresh-overdue');
Schedule::command('loans:assess-penalties')->dailyAt(config('scheduler.penalties_at', '01:40'))->withoutOverlapping(120)
    ->name('loans:assess-penalties');
Schedule::command('savings:accrue-interest')->dailyAt(config('scheduler.accrual_at', '02:10'))->withoutOverlapping(180)
    ->name('savings:accrue-interest');
