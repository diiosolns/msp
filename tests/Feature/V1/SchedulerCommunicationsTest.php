<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Notifications\NotificationMessageService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Phase 8: registered schedules, the institution-scoped scheduled tasks (TenantTaskRunner), notification dispatch
 * with retries, stale-claim recovery and held institutions, and the SMS delivery callback.
 */
final class SchedulerCommunicationsTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_every_registered_schedule_is_named_and_protected_against_overlap(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($e) => trim(preg_replace('/^.*artisan["\']?\s+/', '', (string) $e->command)));
        foreach (['communications:dispatch --limit=500', 'loans:refresh-overdue', 'loans:assess-penalties', 'savings:accrue-interest'] as $command) {
            $this->assertTrue($events->has($command), "{$command} is not scheduled: " . $events->keys()->implode(', '));
            $this->assertTrue($events[$command]->withoutOverlapping, "{$command} may overlap itself");
        }
        $this->assertSame('*/5 * * * *', $events['communications:dispatch --limit=500']->expression);
    }

    /** The cPanel host cron runs `schedule:run` only every 5 minutes, so every task must be due on such a minute. */
    public function test_every_registered_schedule_fires_on_a_five_minute_boundary(): void
    {
        $events = app(Schedule::class)->events();
        $this->assertNotEmpty($events);
        $day = Carbon::parse('2026-04-20 00:00:00', config('app.timezone'));
        foreach ($events as $event) {
            $cron = new \Cron\CronExpression($event->expression);
            $due = 0;
            for ($minute = 0; $minute < 1440; $minute++) {
                $at = $day->copy()->addMinutes($minute);
                if ($cron->isDue($at)) {
                    $this->assertSame(0, $at->minute % 5, "{$event->description} is due at {$at->format('H:i')}, which a */5 cron skips");
                    $due++;
                }
            }
            $this->assertGreaterThan(0, $due, "{$event->description} is never due on a 5-minute boundary");
        }
    }

    public function test_daily_task_times_from_the_environment_are_floored_to_five_minutes(): void
    {
        foreach (['MF_SCHEDULE_OVERDUE_AT' => '01:12', 'MF_SCHEDULE_PENALTIES_AT' => '1:44', 'MF_SCHEDULE_ACCRUAL_AT' => '02:15'] as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        try {
            $config = require base_path('config/scheduler.php');
        } finally {
            foreach (['MF_SCHEDULE_OVERDUE_AT', 'MF_SCHEDULE_PENALTIES_AT', 'MF_SCHEDULE_ACCRUAL_AT'] as $key) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }
        $this->assertSame(['01:10', '01:40', '02:15'], [$config['daily_at'], $config['penalties_at'], $config['accrual_at']]);
    }

    /** Decision D-41: every active institution, under the system identity, holding only the task's code. */
    public function test_a_task_runs_for_every_active_institution_under_the_system_identity(): void
    {
        $this->bootPhase7();
        $systemId = \App\Services\Scheduling\SystemIdentity::userId();
        $system = DB::table('sys_users')->where('id', $systemId)->first();
        $this->assertSame(['system', 0], [$system->status, (int) $system->is_platform_admin]);
        $this->assertSame(0, DB::table('tenant_users')->where('user_id', $systemId)->count(), 'no membership');
        $this->assertSame(0, DB::table('sys_user_roles')->where('user_id', $systemId)->count(), 'no role');

        // No opt-in and nobody named: an overdue loan is refreshed as the screen would.
        [, $loan] = $this->approvedLoan('300000', 3);
        $this->disburse($loan);
        $this->travelTo6('2026-04-20 09:00:00');
        // A run left "running" by a killed process is closed as interrupted by the next run.
        DB::table('sys_scheduled_task_runs')->insert(['task' => 'loans_overdue', 'tenant_id' => $this->t->id, 'status' => 'running',
            'started_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        $before = auth()->guard('web')->id();
        $this->artisan('loans:refresh-overdue')->expectsOutputToContain("Institution {$this->t->id}: completed")->assertSuccessful();
        $this->assertGreaterThan(0, (int) $this->loanRow($loan)->days_past_due);
        $this->assertSame(1, DB::table('sys_scheduled_task_runs')->where('status', 'interrupted')->count());
        $run = DB::table('sys_scheduled_task_runs')->where('tenant_id', $this->t->id)->latest('id')->first();
        $this->assertSame(['completed', $systemId], [$run->status, (int) $run->run_as_user_id]);
        $this->assertSame(1, json_decode($run->summary, true)['changed']);
        $this->assertSame(1, DB::table('sys_scheduled_task_runs')->where('tenant_id', $this->other->id)->where('status', 'completed')->count(),
            'the other active institution ran too');
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('tenant_id', $this->t->id)->where('actor_user_id', $systemId)->count(),
            'the audit trail names the system identity');
        // The identity does not leak into whatever ran before, and holds nothing outside the task.
        $this->assertSame($before, auth()->guard('web')->id());
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        $resolver->forget();
        $this->assertFalse($resolver->allows($this->t->id, $systemId, 'loans.collections.manage'));
        $this->assertFalse($resolver->isActiveMember($this->t->id, $systemId));
        // Inside a task it holds only that task's code.
        app(\App\Services\Scheduling\SystemIdentity::class)->within($this->t->id, ['loans.penalties.assess'], function () use ($resolver, $systemId) {
            $this->assertTrue($resolver->allows($this->t->id, $systemId, 'loans.penalties.assess', (int) $this->t->branch_id));
            $this->assertFalse($resolver->allows($this->t->id, $systemId, 'loans.collections.manage'));
            $this->assertFalse($resolver->allows($this->other->id, $systemId, 'loans.penalties.assess'), 'only the institution being processed');
        });

        // It cannot sign in or be edited.
        auth()->guard('web')->forgetUser();
        $this->flushSession();
        $this->post('/login', ['email' => \App\Services\Scheduling\SystemIdentity::EMAIL, 'password' => 'anything'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Models\User::query()->findOrFail($systemId)->update(['status' => 'active']);
    }

    public function test_the_settings_screen_no_longer_offers_the_scheduler_opt_in(): void
    {
        $this->bootPhase7();
        $this->asMember($this->u['owner'], $this->t->id)->get(route('tenant.settings.index'))->assertOk()
            ->assertDontSee('Scheduled tasks run as staff member')->assertDontSee('settings[scheduler.', false);
    }

    public function test_an_institution_that_is_not_active_is_skipped_and_others_still_run(): void
    {
        $this->bootPhase7();
        DB::table('tenant_institutions')->where('id', $this->other->id)->update(['status' => 'suspended']);
        $this->travelTo6('2026-02-02 09:00:00');
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '100000.0000', 'SDEP-SCHED-1');
        $this->travelTo6('2026-02-12 09:00:00');

        $this->artisan('savings:accrue-interest')->expectsOutputToContain("Institution {$this->other->id}: skipped — Institution status is suspended")
            ->assertSuccessful();
        // 100 000.0000 at 7.3 % a year earns 20.0000 a day; 2 Feb (deposit day) through 11 Feb.
        $this->assertSame('200.0000', number_format((float) DB::table('savings_interest_accruals')->where('savings_account_id', $account)->sum('interest_amount'), 4, '.', ''));
        // Running again accrues nothing twice.
        $this->artisan('savings:accrue-interest')->assertSuccessful();
        $this->assertSame(10, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->count());
    }

    public function test_sms_is_retried_with_backoff_only_when_the_provider_certainly_did_not_take_it(): void
    {
        $this->bootSms();
        $id = $this->queue('sms');
        Http::fake(['sms.example.test/*' => Http::sequence()->push(['error' => 'busy'], 503)->push(['error' => 'busy'], 503)->push(['error' => 'busy'], 503)]);

        $this->artisan('communications:dispatch')->assertSuccessful();
        $m = $this->message($id);
        $this->assertSame('scheduled', $m->status);
        $this->assertSame(now()->addMinutes(5)->toDateTimeString(), Carbon::parse($m->scheduled_at)->toDateTimeString());
        $this->artisan('communications:dispatch')->assertSuccessful();
        Http::assertSentCount(1); // not due yet

        $this->travel(6)->minutes();
        $this->artisan('communications:dispatch')->assertSuccessful();
        $this->assertSame(now()->addMinutes(15)->toDateTimeString(), Carbon::parse($this->message($id)->scheduled_at)->toDateTimeString());
        $this->travel(16)->minutes();
        $this->artisan('communications:dispatch')->assertSuccessful();
        $m = $this->message($id);
        $this->assertSame(['failed', 3], [$m->status, DB::table('notif_delivery_logs')->where('message_id', $id)->count()]);
        $this->assertStringContainsString('HTTP 503', (string) $m->failure_reason);
    }

    public function test_a_rejection_or_an_unknown_outcome_is_not_retried_automatically(): void
    {
        $this->bootSms();
        // One fake for the run (later Http::fake calls would not replace an earlier stub): the recipient picks the outcome.
        Http::fake(['sms.example.test/*' => function ($request) {
            return match ($request['to']) {
                '+255700000422' => Http::response(['error' => 'invalid number'], 422),
                '+255700000028' => throw new ConnectionException('cURL error 28: Operation timed out after 15001 milliseconds'),
                default => throw new ConnectionException('cURL error 7: Failed to connect to sms.example.test port 443: Connection refused'),
            };
        }]);
        $rejected = $this->queue('sms', ['recipient' => '+255700000422']);
        $timedOut = $this->queue('sms', ['recipient' => '+255700000028']);
        $refused = $this->queue('sms', ['recipient' => '+255700000007']);
        $this->artisan('communications:dispatch')->assertSuccessful();
        $this->assertSame('failed', $this->message($rejected)->status);
        $this->assertSame('failed', $this->message($timedOut)->status, 'A timeout may have been delivered: it must not be resent automatically.');
        $this->assertSame('scheduled', $this->message($refused)->status);
        $this->assertSame([false, false, true], DB::table('notif_delivery_logs')->orderBy('message_id')->pluck('response_payload')
            ->map(fn ($p) => json_decode($p, true)['retryable'])->all());

        $this->assertTrue(NotificationMessageService::notAccepted(new ConnectionException('cURL error 6: Could not resolve host: x')));
        $this->assertFalse(NotificationMessageService::notAccepted(new \RuntimeException('SMS provider token is not configured.')));
    }

    public function test_staff_may_resend_an_unknown_delivery_only_with_a_confirmation_and_a_reason(): void
    {
        $this->bootSms();
        Http::fake(['sms.example.test/*' => function ($request) {
            return $request['to'] === '+255700000028'
                ? throw new ConnectionException('cURL error 28: Operation timed out after 15001 milliseconds')
                : Http::response(['error' => 'invalid number'], 422);
        }]);
        $unknown = $this->queue('sms', ['recipient' => '+255700000028']);
        $rejected = $this->queue('sms', ['recipient' => '+255700000422']);
        $this->artisan('communications:dispatch')->assertSuccessful();
        $this->assertStringStartsWith('Delivery is unknown:', (string) $this->message($unknown)->failure_reason);
        $this->assertSame('unknown', json_decode((string) DB::table('notif_delivery_logs')->where('message_id', $unknown)->value('response_payload'), true)['outcome']);
        $this->assertFalse(NotificationMessageService::deliveryUnknown($this->message($rejected)));

        // The screen warns and asks for the confirmation; a plain retry of an unknown delivery is refused.
        $this->as('owner')->get(route('notifications.show', $unknown))->assertOk()
            ->assertSee('Delivery of this message is unknown')->assertSee('Resend message')->assertSee('name="resend_reason"', false);
        $this->as('owner')->post(route('notifications.retry', $unknown))->assertSessionHasErrors(['confirm_unknown', 'resend_reason']);
        $this->as('owner')->post(route('notifications.retry', $unknown), ['confirm_unknown' => '1', 'resend_reason' => 'short'])
            ->assertSessionHasErrors(['resend_reason']);
        $this->assertSame('failed', $this->message($unknown)->status);

        $this->as('owner')->post(route('notifications.retry', $unknown), ['confirm_unknown' => '1',
            'resend_reason' => 'Provider log shows no submission for this number.'])->assertSessionHasNoErrors();
        $this->assertSame('queued', $this->message($unknown)->status);
        $audit = DB::table('audit_logs')->where('entity_type', 'notif_messages')->where('entity_id', $unknown)->latest('id')->first();
        $this->assertSame('communications.message.resent_unknown', $audit->action);
        $this->assertStringContainsString('Provider log shows no submission', (string) $audit->after_values);

        // A failure the provider certainly refused is retried without the confirmation, as before.
        $this->as('owner')->post(route('notifications.retry', $rejected))->assertSessionHasNoErrors();
        $this->assertSame('queued', $this->message($rejected)->status);
        $this->assertSame('communications.message.retried', DB::table('audit_logs')->where('entity_id', $rejected)
            ->where('entity_type', 'notif_messages')->latest('id')->value('action'));

        // A message that has not failed cannot be resent.
        $this->as('owner')->post(route('notifications.retry', $unknown), ['confirm_unknown' => '1', 'resend_reason' => 'Trying again for a second time.'])
            ->assertSessionHasErrors(['status']);
    }

    public function test_success_stale_claims_held_institutions_and_single_claim(): void
    {
        $this->bootSms();
        Http::fake(['sms.example.test/*' => Http::response(['success' => true, 'message_id' => 'PRV-1'])]);
        $sent = $this->queue('sms');

        // A message a killed worker left "processing" for 20 minutes is failed as "delivery unknown"; a fresh claim is left alone.
        $stale = $this->queue('sms', ['status' => 'processing', 'updated_at' => now()->subMinutes(20)]);
        $fresh = $this->queue('sms', ['status' => 'processing', 'updated_at' => now()->subMinutes(2)]);
        // An institution that switched notifications off keeps its messages queued.
        DB::table('tenant_settings')->insert(['tenant_id' => $this->other->id, 'setting_key' => 'notifications.enabled',
            'setting_value' => json_encode(['value' => false]), 'created_at' => now(), 'updated_at' => now()]);
        $held = $this->queue('sms', ['tenant_id' => $this->other->id]);

        $this->artisan('communications:dispatch')->expectsOutputToContain('Marked 1 interrupted message')->assertSuccessful();
        $this->assertSame('sent', $this->message($sent)->status);
        $this->assertSame('PRV-1', DB::table('notif_delivery_logs')->where('message_id', $sent)->value('provider_message_id'));
        $this->assertSame('failed', $this->message($stale)->status);
        $this->assertStringContainsString('delivery is unknown', (string) $this->message($stale)->failure_reason);
        $this->assertSame('processing', $this->message($fresh)->status);
        $this->assertSame('queued', $this->message($held)->status);
        Http::assertSentCount(1);

        // A second worker cannot claim a message that is no longer queued.
        $this->assertFalse(app(NotificationMessageService::class)->dispatch($this->t->id, $sent));
    }

    public function test_the_sms_delivery_callback_is_reachable_without_a_session_and_checks_the_signature(): void
    {
        $this->bootSms();
        config(['communications.sms.webhook_secret' => 'test-webhook-secret']);
        Http::fake(['sms.example.test/*' => Http::response(['success' => true, 'message_id' => 'PRV-77'])]);
        $id = $this->queue('sms');
        $this->artisan('communications:dispatch')->assertSuccessful();

        $route = app('router')->getRoutes()->getByName('communications.webhooks.sms');
        $this->assertNotContains('auth:sanctum', $route->gatherMiddleware());
        $this->assertNotContains('tenant', $route->gatherMiddleware());

        $body = json_encode(['tenant_id' => $this->t->id, 'provider_message_id' => 'PRV-77', 'status' => 'delivered']);
        $this->call('POST', route('communications.webhooks.sms'), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_COMMUNICATIONS_SIGNATURE' => str_repeat('0', 64)], $body)->assertStatus(401);
        $this->assertSame('sent', $this->message($id)->status);

        $this->call('POST', route('communications.webhooks.sms'), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_COMMUNICATIONS_SIGNATURE' => hash_hmac('sha256', $body, 'test-webhook-secret')], $body)
            ->assertOk();
        $this->assertSame('delivered', $this->message($id)->status);
    }

    public function test_a_failed_background_job_reaches_the_platform_monitoring_screens_and_can_be_retried(): void
    {
        config(['queue.default' => 'database']);
        $admin = $this->user('platform-admin', true);
        \Tests\Support\FailingProbeJob::dispatch()->onQueue('probe');
        $this->assertSame(1, DB::table('jobs')->count());
        $this->actingAs($admin)->get(route('platform.monitoring.jobs'))->assertOk()->assertSee('probe');

        $this->artisan('queue:work', ['--once' => true, '--queue' => 'probe', '--stop-when-empty' => true]);
        $uuid = (string) DB::table('sys_failed_jobs')->value('uuid');
        $this->assertNotSame('', $uuid, 'A failed job must land in sys_failed_jobs, the table the platform screen reads.');
        $this->actingAs($admin)->get(route('platform.monitoring.failed-jobs'))->assertOk()->assertSee($uuid)
            ->assertDontSee('Retry and forget actions are disabled');
        $this->actingAs($admin)->post(route('platform.monitoring.failed-jobs.retry', $uuid))->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('sys_failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count(), 'Retry puts the job back on the queue.');
    }

    private function bootSms(): void
    {
        Carbon::setTestNow('2026-03-02 09:00:00');
        $this->bootPhase5();
        config(['communications.sms.url' => 'https://sms.example.test/send', 'communications.sms.token' => 'sandbox-token']);
    }

    private function queue(string $channel, array $extra = []): int
    {
        return DB::table('notif_messages')->insertGetId($extra + ['tenant_id' => $this->t->id, 'channel' => $channel,
            'recipient' => '+255700000001', 'body' => 'Your repayment is due.', 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function message(int $id): object
    {
        return DB::table('notif_messages')->where('id', $id)->first();
    }
}
