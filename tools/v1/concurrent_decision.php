<?php

declare(strict_types=1);

/**
 * Concurrency harness for loan decisions (Phase 4). Runs against a DISPOSABLE database only.
 *
 *   php tools/v1/concurrent_decision.php setup  <db>                      -> JSON fixture ids
 *   php tools/v1/concurrent_decision.php decide <db> <fixture-json> <who> <entry> <decision> <amount> <start-at>
 *
 * <db> must match msp_*test*; the script switches the default connection to it after boot and
 * verifies DATABASE() before any write, so a cached configuration cannot redirect it elsewhere.
 * Each "decide" waits until <start-at> (unix time, float) and then calls LoanApprovalService::decide
 * with the decision token taken at setup, exactly as a browser holding the same page would.
 * No real credentials, documents or money movements are created.
 */

use App\Services\Loans\LoanApprovalService;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

[$script, $mode, $database] = array_pad($argv, 3, null);
if (!in_array($mode, ['setup', 'decide'], true) || !is_string($database) || !preg_match('/^msp_[a-z0-9_]*test[a-z0-9_]*$/', $database)) {
    fwrite(STDERR, "usage: setup|decide <msp_*test* database> ...\n");
    exit(2);
}

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database]);
DB::purge('mysql');
DB::reconnect('mysql');
if (DB::selectOne('select database() as db')->db !== $database) {
    fwrite(STDERR, "refusing: connected to the wrong database\n");
    exit(2);
}

if ($mode === 'setup') {
    Artisan::call('migrate:fresh', ['--force' => true]);
    Artisan::call('db:seed', ['--class' => \Database\Seeders\MicrofinancePermissionSeeder::class, '--force' => true]);
    $now = now();
    $tenant = DB::table('tenant_institutions')->insertGetId(['uuid' => (string) Str::uuid(), 'code' => 'CC', 'slug' => 'cc',
        'legal_name' => 'Concurrency Institution', 'institution_type' => 'microfinance', 'email' => 'cc@example.test',
        'country_code' => 'TZ', 'currency_code' => 'TZS', 'timezone' => 'Africa/Dar_es_Salaam', 'status' => 'active',
        'created_at' => $now, 'updated_at' => $now]);
    Artisan::call('db:seed', ['--class' => \Database\Seeders\MicrofinanceTenantRoleSeeder::class, '--force' => true]);
    $branch = DB::table('branch_offices')->insertGetId(['tenant_id' => $tenant, 'code' => 'CC-HQ', 'name' => 'CC HQ',
        'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    $user = function (string $handle, ?string $role) use ($tenant, $branch, $now): int {
        $id = DB::table('sys_users')->insertGetId(['uuid' => (string) Str::uuid(), 'name' => $handle, 'email' => "{$handle}@example.test",
            'password' => bcrypt(Str::random(32)), 'status' => 'active', 'is_platform_admin' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('tenant_users')->insert(['tenant_id' => $tenant, 'user_id' => $id, 'is_owner' => $role === null,
            'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        if ($role !== null) {
            DB::table('branch_user_assignments')->insert(['tenant_id' => $tenant, 'branch_id' => $branch, 'user_id' => $id,
                'is_primary' => 1, 'assigned_at' => $now->copy()->subDay(), 'created_at' => $now, 'updated_at' => $now]);
            DB::table('sys_user_roles')->insert(['tenant_id' => $tenant, 'user_id' => $id, 'branch_id' => $branch,
                'role_id' => DB::table('sys_roles')->where('tenant_id', $tenant)->where('name', $role)->value('id'),
                'assigned_at' => $now->copy()->subDay(), 'created_at' => $now, 'updated_at' => $now]);
        }
        return $id;
    };
    $users = ['owner' => $user('cc-owner', null), 'officer' => $user('cc-officer', 'Loan Officer'),
        'approver1' => $user('cc-approver1', 'Credit Approver'), 'approver2' => $user('cc-approver2', 'Credit Approver')];
    $permission = DB::table('sys_permissions')->where('code', 'loans.approvals.decide')->value('id');
    foreach (['approver1', 'approver2'] as $who) {
        DB::table('sys_user_permissions')->insert(['tenant_id' => $tenant, 'user_id' => $users[$who], 'permission_id' => $permission,
            'effect' => 'allow', 'branch_id' => null, 'created_at' => $now, 'updated_at' => $now]);
    }
    DB::table('sys_approval_limits')->insert(['tenant_id' => $tenant, 'role_id' => DB::table('sys_roles')->where('tenant_id', $tenant)
        ->where('name', 'Credit Approver')->value('id'), 'user_id' => null, 'transaction_type' => 'loan_approval', 'currency_code' => 'TZS',
        'maximum_amount' => '1000000.0000', 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $product = DB::table('loan_products')->insertGetId(['tenant_id' => $tenant, 'code' => 'CC-P', 'name' => 'Race product',
        'currency_code' => 'TZS', 'min_principal' => '1000', 'max_principal' => '5000000', 'min_term' => 1, 'max_term' => 24,
        'term_unit' => 'month', 'interest_method' => 'flat', 'annual_interest_rate' => '20', 'repayment_frequency' => 'monthly',
        'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    $applications = [];
    foreach (['two_approvers', 'two_entry_points', 'approve_vs_reject'] as $scenario) {
        // D-17: approval limits cumulate per client, so each scenario has its own client.
        $client = DB::table('client_profiles')->insertGetId(['tenant_id' => $tenant, 'branch_id' => $branch, 'uuid' => (string) Str::uuid(),
            'client_number' => 'CC-' . $scenario, 'client_type' => 'individual', 'first_name' => 'Race', 'last_name' => 'Client', 'phone' => '+255700000009',
            'kyc_status' => 'approved', 'status' => 'active', 'kyc_version' => 1, 'registered_by' => $users['officer'],
            'registered_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('loan_applications')->insertGetId(['tenant_id' => $tenant, 'branch_id' => $branch, 'uuid' => (string) Str::uuid(),
            'application_number' => 'CC-' . $scenario, 'client_id' => $client, 'loan_product_id' => $product, 'requested_amount' => '500000',
            'term' => 6, 'term_unit' => 'month', 'interest_rate' => '20', 'submitted_at' => $now->copy()->subHour(), 'status' => 'under_review',
            'assigned_officer_id' => $users['officer'], 'created_at' => $now, 'updated_at' => $now]);
        DB::table('loan_appraisals')->insert(['tenant_id' => $tenant, 'application_id' => $id, 'officer_id' => $users['officer'],
            'income' => '900000', 'expenses' => '200000', 'existing_debt' => '0', 'recommended_amount' => '500000',
            'recommendation' => 'recommend_approval', 'appraised_at' => $now->copy()->subMinutes(30), 'created_at' => $now, 'updated_at' => $now]);
        $applications[$scenario] = $id;
    }
    $tokens = [];
    foreach ($applications as $scenario => $id) {
        $tokens[$scenario] = app(LoanApprovalService::class)->decisionToken(DB::table('loan_applications')->where('id', $id)->first());
    }
    echo json_encode(['tenant' => $tenant, 'users' => $users, 'applications' => $applications, 'tokens' => $tokens]);
    exit(0);
}

[, , , $fixtureJson, $who, $entry, $decision, $amount, $startAt] = $argv;
$fixture = json_decode($fixtureJson, true, 512, JSON_THROW_ON_ERROR);
$parts = explode(':', $entry);
$scenario = $parts[0];
$permission = ($parts[1] ?? 'register') === 'queue' ? 'approvals.decide' : 'loans.approvals.decide';
auth()->guard()->setUser(\App\Models\User::query()->findOrFail($fixture['users'][$who]));
app(TenantContext::class)->set((int) $fixture['tenant']);
$service = app(LoanApprovalService::class);
DB::selectOne('select 1'); // connection open before the barrier
while (microtime(true) < (float) $startAt) usleep(200);
$started = microtime(true);
try {
    $approval = $service->decide((int) $fixture['applications'][$scenario], ['decision' => $decision,
        'approved_amount' => $amount === '-' ? null : $amount, 'notes' => 'Concurrent decision by ' . $who,
        'decision_token' => $fixture['tokens'][$scenario]], $permission);
    echo json_encode(['who' => $who, 'ok' => true, 'approval_id' => $approval->id, 'started' => $started, 'finished' => microtime(true)]);
} catch (\Illuminate\Validation\ValidationException $e) {
    echo json_encode(['who' => $who, 'ok' => false, 'error' => $e->errors(), 'started' => $started, 'finished' => microtime(true)]);
} catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
    echo json_encode(['who' => $who, 'ok' => false, 'error' => $e->getStatusCode() . ' ' . $e->getMessage(), 'started' => $started]);
}
