<?php

declare(strict_types=1);

namespace App\Services\Setup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9C: the steps that make a newly registered institution ready to serve clients, each worked out from the
 * institution's own records (nothing is stored, so a step is ticked the moment its records exist and unticked if
 * they are removed). Shown to the institution (Setup guide) and to the platform (Institution setup), with the
 * screen where each step is done. "by" says who normally does it: the platform or the institution.
 */
final class InstitutionSetupGuide
{
    /** @return array{steps:list<array<string,mixed>>,completed:int,total:int,percentage:int,next:?array<string,mixed>} */
    public function for(int $tenantId): array
    {
        $tenant = DB::table('tenant_institutions')->where('id', $tenantId)->first() ?? abort(404);
        $t = fn (string $table) => DB::table($table)->where('tenant_id', $tenantId);
        $owners = DB::table('tenant_users')->where('tenant_id', $tenantId)->where('is_owner', true)->where('status', 'active')->pluck('user_id');
        $staff = DB::table('tenant_users')->where('tenant_id', $tenantId)->where('status', 'active')->where('is_owner', false)->pluck('user_id');
        $withRole = $staff->isEmpty() ? 0 : DB::table('sys_user_roles')->where('tenant_id', $tenantId)->whereIn('user_id', $staff)->distinct()->count('user_id');

        $steps = [
            $this->step('registration', 'Register the institution and its owner', 'platform',
                'The platform records the legal name, registration and licence numbers, contact details and the owner who signs in first.',
                filled($tenant->legal_name) && filled($tenant->registration_number) && filled($tenant->email) && filled($tenant->phone) && $owners->isNotEmpty(),
                'tenant.settings.profile', 'platform.tenants.edit'),
            $this->step('subscription', 'Subscribe to a plan', 'platform',
                'The platform starts an active or trial subscription; the plan sets how many branches, staff and clients can be added.',
                $t('sub_subscriptions')->whereIn('status', ['active', 'trialing'])->exists(), 'tenant.subscription.index', 'platform.subscriptions.create'),
            $this->step('activation', 'Activate the institution', 'platform',
                'The platform approves the institution after its checks; until then nobody can work inside it.',
                $tenant->status === 'active', null, 'platform.onboarding.index'),
            $this->step('owner_security', 'Secure the owner sign-in with two-factor authentication', 'institution',
                'Each owner opens My profile, Two-factor authentication, scans the code and keeps the recovery codes.',
                $owners->isNotEmpty() && DB::table('sys_users')->whereIn('id', $owners)->whereNull('two_factor_confirmed_at')->doesntExist(),
                'profile.two-factor', null),
            $this->step('profile', 'Complete the institution profile', 'institution',
                'Check the legal name, contacts, address, licence number and expiry shown on receipts and reports.',
                filled($tenant->legal_name) && filled($tenant->email) && filled($tenant->phone) && filled($tenant->address) && filled($tenant->license_number),
                'tenant.settings.profile', 'platform.tenants.edit'),
            $this->step('branches', 'Create the branches', 'institution',
                'Add every branch that serves clients. Staff, cash and loans belong to a branch.',
                $t('branch_offices')->where('status', 'active')->exists(), 'branches.index', null),
            $this->step('staff', 'Add staff members', 'institution',
                'Invite each staff member with their own email; never share the owner sign-in.',
                $staff->isNotEmpty(), 'users.create', null),
            $this->step('roles', 'Give every staff member a role', 'institution',
                'Assign the role that matches the job (cashier, loan officer, accountant...). Roles decide what each person can do.',
                $staff->isNotEmpty() && $withRole >= $staff->count(), 'users.role-assignments.index', null),
            $this->step('fiscal_year', 'Open a financial year and its periods', 'platform',
                'A financial year with open periods is needed before anything can be posted to the ledger.',
                $t('acc_fiscal_years')->where('status', 'open')->exists() && $t('acc_fiscal_periods')->where('status', 'open')->exists(),
                'accounting.periods.index', 'platform.tenants.accounting.index'),
            $this->step('chart', 'Set up the chart of accounts', 'institution',
                'Load the standard chart or create the accounts the institution reports on.',
                $t('acc_chart_of_accounts')->where('status', 'active')->exists(), 'accounting.chart-of-accounts.index', 'platform.tenants.accounting.index'),
            $this->step('mappings', 'Map transactions to ledger accounts', 'institution',
                'Choose the debit and credit accounts for disbursements, repayments, deposits, fees and interest.',
                $t('acc_gl_mappings')->where('active', true)->exists(), 'accounting.mappings.index', 'platform.tenants.accounting.index'),
            $this->step('cash', 'Register cash boxes or bank accounts', 'institution',
                'Each till and bank account gets its own ledger account so cash can be counted and reconciled.',
                $t('acc_cashboxes')->exists() || $t('acc_bank_accounts')->exists(), 'accounting.cashboxes.index', null),
            $this->step('kyc', 'Choose the KYC documents clients must provide', 'institution',
                'List the identity and address documents required before a client can borrow or save.',
                $t('tenant_kyc_requirements')->exists(), 'tenant.kyc-requirements.index', null),
            $this->step('loan_products', 'Create loan products', 'institution',
                'Set the amounts, terms, interest, fees and penalties of each loan offered.',
                $t('loan_products')->where('status', 'active')->exists(), 'loans.products.index', null),
            $this->step('savings_products', 'Create savings products', 'institution',
                'Set the minimum balances, interest and withdrawal rules of each savings account offered.',
                $t('savings_products')->where('status', 'active')->exists(), 'savings.products.index', null),
            $this->step('approval_limits', 'Set approval limits', 'institution',
                'Decide how much each role may approve; larger loans need more senior approvers.',
                $t('sys_approval_limits')->where('active', true)->exists(), 'settings.approval-limits.index', null),
            $this->step('notifications', 'Prepare customer messages', 'institution',
                'Write the SMS and email templates sent to clients (reminders, receipts), or switch notifications off in Business settings.',
                $t('notif_templates')->where('enabled', true)->exists() || $this->setting($tenantId, 'notifications.enabled') === false,
                'notifications.templates.index', null),
        ];

        return self::summarise($steps);
    }

    /** @param list<array<string,mixed>> $steps */
    public static function summarise(array $steps): array
    {
        $completed = count(array_filter($steps, fn ($s) => $s['done']));
        $total = count($steps);
        $next = null;
        foreach ($steps as $s) {
            if (!$s['done']) { $next = $s; break; }
        }
        return ['steps' => $steps, 'completed' => $completed, 'total' => $total,
            'percentage' => $total ? (int) floor(100 * $completed / $total) : 100, 'next' => $next];
    }

    private function step(string $key, string $title, string $by, string $help, bool $done, ?string $route, ?string $platformRoute): array
    {
        return compact('key', 'title', 'by', 'help', 'done', 'route') + ['platform_route' => $platformRoute];
    }

    private function setting(int $tenantId, string $key): mixed
    {
        if (!Schema::hasTable('tenant_settings')) return null;
        $raw = DB::table('tenant_settings')->where('tenant_id', $tenantId)->where('setting_key', $key)->value('setting_value');
        return $raw === null ? null : (json_decode((string) $raw, true)['value'] ?? null);
    }
}
