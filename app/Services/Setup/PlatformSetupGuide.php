<?php

declare(strict_types=1);

namespace App\Services\Setup;

use App\Services\Access\PlatformPermissionResolver;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9C: the steps that make the platform ready to register and serve institutions, worked out from records
 * and configuration (nothing is stored). Shown to platform staff on Platform setup.
 */
final class PlatformSetupGuide
{
    public function __construct(private readonly PlatformPermissionResolver $platform) {}

    /** @return array{steps:list<array<string,mixed>>,completed:int,total:int,percentage:int,next:?array<string,mixed>} */
    public function steps(): array
    {
        $staff = DB::table('sys_users')->where('is_platform_admin', true)->where('status', 'active')->get(['id', 'two_factor_confirmed_at']);
        $roles = $staff->mapWithKeys(fn ($u) => [$u->id => $this->platform->roles((int) $u->id)]);
        $supers = $staff->filter(fn ($u) => in_array(PlatformPermissionResolver::SUPER_ROLE, $roles[$u->id], true));
        $smsUrl = (string) config('communications.sms.url', '');
        $active = DB::table('tenant_institutions')->where('status', 'active')->pluck('id');

        $steps = [
            $this->step('owner', 'Create the platform owner', 'Run php artisan v1:platform-admin on the server once; it creates the first Platform Super Administrator.',
                $supers->isNotEmpty(), 'platform.users.index'),
            $this->step('owner_security', 'Turn on two-factor authentication for every Super Administrator',
                'Each Super Administrator opens My profile, Two-factor authentication and confirms a code. Platform sign-ins control every institution.',
                $supers->isNotEmpty() && $supers->every(fn ($u) => $u->two_factor_confirmed_at !== null), 'profile.two-factor'),
            $this->step('team', 'Add platform staff with the least role they need',
                'Add billing, support and security staff as separate platform users and give each one role (Billing Manager, Support Agent, Security Auditor...). Every platform user must hold a role.',
                $staff->count() > 1 && $staff->every(fn ($u) => $roles[$u->id] !== []), 'platform.access.index'),
            $this->step('currencies', 'Enable the currencies institutions use', 'Add each currency with its decimal places and mark it active.',
                DB::table('sys_currencies')->where('active', true)->exists(), 'platform.currencies.index'),
            $this->step('countries', 'Add the countries institutions operate in', 'Countries are used for registration and client addresses.',
                DB::table('sys_countries')->exists(), 'platform.countries.index'),
            $this->step('plans', 'Publish subscription plans', 'Create at least one active plan with its price and limits on branches, staff and clients.',
                DB::table('sub_plans')->where('is_active', true)->exists(), 'platform.plans.index'),
            $this->step('mail', 'Configure outgoing email', 'Set MAIL_MAILER and the SMTP settings in the server .env file so password resets and notices reach people.',
                !in_array((string) config('mail.default'), ['', 'log', 'array'], true), 'platform.monitoring.integrations'),
            $this->step('sms', 'Configure the SMS gateway', 'Set SMS_PROVIDER_URL (https) and SMS_PROVIDER_TOKEN in the server .env file so institutions can send SMS.',
                str_starts_with(strtolower($smsUrl), 'https://') && (string) config('communications.sms.token', '') !== '', 'platform.monitoring.integrations'),
            $this->step('scheduler', 'Start the scheduler and the queue worker',
                'Add the cron entry for php artisan schedule:run and keep a queue worker running; this step ticks after the first scheduled run in the last two days.',
                DB::table('sys_scheduled_task_runs')->where('started_at', '>=', now()->subDays(2))->exists(), 'platform.monitoring.jobs'),
            $this->step('first_institution', 'Register the first institution', 'Register the institution with its owner, then follow its Institution setup guide.',
                DB::table('tenant_institutions')->exists(), 'platform.tenants.create'),
            $this->step('institution_live', 'Activate an institution with a subscription',
                'Approve the institution on Institution onboarding and start its subscription so its staff can sign in and work.',
                $active->isNotEmpty() && DB::table('sub_subscriptions')->whereIn('tenant_id', $active)->whereIn('status', ['active', 'trialing'])->exists(),
                'platform.onboarding.index'),
        ];
        return InstitutionSetupGuide::summarise($steps);
    }

    private function step(string $key, string $title, string $help, bool $done, ?string $route): array
    {
        return ['key' => $key, 'title' => $title, 'by' => 'platform', 'help' => $help, 'done' => $done, 'route' => $route, 'platform_route' => null];
    }
}
