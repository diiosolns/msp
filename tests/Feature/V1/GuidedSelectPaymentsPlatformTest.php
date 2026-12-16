<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Support\FormOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guided selects instead of typed codes, payments, platform and search filters: platform webhooks pick a business
 * event, API client abilities are checkboxes, the platform chart of accounts uses currency and parent-code selects,
 * settlements pick the waiting record instead of typing its id, reconciliations assign an investigator by name,
 * search filters list the values present (audit, savings, providers, loans) and money boxes are number inputs with
 * example placeholders.
 */
final class GuidedSelectPaymentsPlatformTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase5();
    }

    private ?\App\Models\User $admin = null;

    private function platformAdmin(): static
    {
        $this->admin ??= $this->user('guided-platform-admin', true);
        return $this->actingAs($this->admin);
    }

    public function test_api_client_abilities_are_checkboxes_and_unknown_abilities_are_refused(): void
    {
        $form = $this->platformAdmin()->get(route('platform.api-clients.create'))->assertOk();
        foreach (FormOptions::apiAbilities() as $value => $label) {
            $form->assertSee('name="abilities[]" value="' . $value . '"', false)->assertSee($label);
        }
        $form->assertDontSee('<textarea name="abilities"', false);

        $this->platformAdmin()->post(route('platform.api-clients.store'), ['tenant_id' => $this->t->id, 'name' => 'Core banking',
            'abilities' => ['clients:read', 'admin:everything']])->assertSessionHasErrors('abilities.1');
        $this->platformAdmin()->post(route('platform.api-clients.store'), ['tenant_id' => $this->t->id, 'name' => 'Core banking',
            'abilities' => ['clients:read', 'loans:read']])->assertSessionHasNoErrors();
        $client = DB::table('sys_api_clients')->orderByDesc('id')->first();
        $this->assertSame(['clients:read', 'loans:read'], json_decode($client->abilities, true));

        // A stored ability outside today's list stays ticked on edit and survives a save.
        DB::table('sys_api_clients')->where('id', $client->id)->update(['abilities' => json_encode(['clients:read', 'reports:read'])]);
        $this->platformAdmin()->get(route('platform.api-clients.edit', $client->id))->assertOk()
            ->assertSee('reports:read (old value)')->assertSee('value="reports:read" checked', false);
        $this->platformAdmin()->put(route('platform.api-clients.update', $client->id), ['name' => 'Core banking',
            'abilities' => ['clients:read', 'reports:read']])->assertSessionHasNoErrors();
        $this->assertSame(['clients:read', 'reports:read'], json_decode(DB::table('sys_api_clients')->where('id', $client->id)->value('abilities'), true));
        // Older clients that still post one ability per line are accepted.
        $this->platformAdmin()->put(route('platform.api-clients.update', $client->id), ['name' => 'Core banking', 'abilities' => "savings:read\nloans:write"])
            ->assertSessionHasNoErrors();
        $this->assertSame(['savings:read', 'loans:write'], json_decode(DB::table('sys_api_clients')->where('id', $client->id)->value('abilities'), true));
    }

    public function test_webhook_event_type_is_a_select_of_business_events(): void
    {
        $form = $this->platformAdmin()->get(route('platform.webhooks.create'))->assertOk();
        $form->assertSee('<select name="event_type"', false)->assertSee('value="loan.disbursement.completed"', false)->assertSee('Loan disbursed');

        $post = fn (string $event) => $this->platformAdmin()->post(route('platform.webhooks.store'), ['tenant_id' => $this->t->id,
            'event_type' => $event, 'target_url' => 'https://hooks.example.com/msp', 'active' => 1]);
        $post('loan.disbursed')->assertSessionHasErrors('event_type');
        $post('loan.repayment.posted')->assertSessionHasNoErrors();
        $id = (int) DB::table('sys_webhook_subscriptions')->max('id');
        $this->platformAdmin()->get(route('platform.webhooks.index'))->assertSee('Loan repayment posted');

        // A subscription saved before the list existed keeps its event.
        DB::table('sys_webhook_subscriptions')->where('id', $id)->update(['event_type' => 'custom.event']);
        $this->platformAdmin()->get(route('platform.webhooks.edit', $id))->assertOk()->assertSee('(old value: custom.event)');
        $this->platformAdmin()->put(route('platform.webhooks.update', $id), ['event_type' => 'custom.event',
            'target_url' => 'https://hooks.example.com/msp', 'active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('custom.event', DB::table('sys_webhook_subscriptions')->where('id', $id)->value('event_type'));
    }

    public function test_platform_chart_of_accounts_uses_currency_and_parent_selects(): void
    {
        $page = $this->platformAdmin()->get(route('platform.tenants.accounting.index', $this->t->id))->assertOk();
        $page->assertSee('<select name="currency_code"', false)->assertSee('class="form-select form-select-sm parent"', false)
            ->assertSee('placeholder="e.g. 1150"', false)->assertDontSee('<input class="form-control form-control-sm parent"', false);

        $add = fn (string $code, string $currency) => $this->platformAdmin()->post(route('platform.tenants.accounting.store', $this->t->id), [
            'account_code' => $code, 'account_name' => 'Petty cash', 'account_type' => 'asset', 'normal_balance' => 'debit',
            'currency_code' => $currency, 'status' => 'active']);
        $add('1191', 'XYZ')->assertSessionHasErrors('currency_code');
        $add('1192', 'tzs')->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('acc_chart_of_accounts')->where('tenant_id', $this->t->id)->where('account_code', '1192')->exists());
    }

    public function test_reconciliation_investigators_are_users_allowed_in_that_scope(): void
    {
        $tenant = (int) $this->t->id;
        $investigators = FormOptions::usersWithPermission($tenant, 'payments.reconciliations.investigate', (int) $this->t->branch_id);
        $this->assertNotEmpty($investigators);
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        foreach (array_keys($investigators) as $id) {
            $this->assertTrue($resolver->allows($tenant, (int) $id, 'payments.reconciliations.investigate', (int) $this->t->branch_id));
        }
        $this->assertArrayNotHasKey((string) $this->u['outsider']->id, $investigators);
        // A user assigned before losing access is still shown, marked as no longer eligible.
        $kept = FormOptions::usersWithPermission($tenant, 'payments.reconciliations.investigate', (int) $this->t->branch_id, false, $this->u['outsider']->id);
        $this->assertStringContainsString('(no longer eligible)', $kept[(string) $this->u['outsider']->id]);
    }

    public function test_open_settlement_lists_records_waiting_for_settlement(): void
    {
        $t = $this->t;
        DB::table('pay_methods')->insert(['tenant_id' => $t->id, 'code' => 'CASH', 'name' => 'Cash', 'method_type' => 'cash', 'enabled' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        $client = DB::table('client_profiles')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'client_number' => 'C-GS1', 'client_type' => 'individual', 'first_name' => 'Asha', 'last_name' => 'Said', 'kyc_status' => 'verified',
            'status' => 'active', 'registered_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('loan_products')->insertGetId(['tenant_id' => $t->id, 'code' => 'LPGS', 'name' => 'LP', 'currency_code' => 'TZS',
            'min_principal' => '1', 'max_principal' => '1000000', 'term_unit' => 'month', 'interest_method' => 'flat', 'annual_interest_rate' => '0',
            'repayment_frequency' => 'monthly', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $application = DB::table('loan_applications')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'application_number' => 'A-GS1', 'client_id' => $client, 'loan_product_id' => $product, 'requested_amount' => '500',
            'term_unit' => 'month', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $loan = DB::table('loan_accounts')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'loan_number' => 'LN-GS-0001', 'application_id' => $application, 'client_id' => $client, 'loan_product_id' => $product, 'currency_code' => 'TZS',
            'principal_amount' => '500', 'annual_interest_rate' => '0', 'interest_method' => 'flat', 'term_unit' => 'month',
            'repayment_frequency' => 'monthly', 'principal_outstanding' => '500', 'interest_outstanding' => '0', 'fees_outstanding' => '0',
            'penalty_outstanding' => '0', 'total_paid' => '0', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $pending = fn (string $receipt, string $status) => DB::table('loan_repayments')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id,
            'loan_id' => $loan, 'receipt_number' => $receipt, 'amount' => '120', 'currency_code' => 'TZS', 'payment_method' => 'cash',
            'value_date' => '2026-02-10', 'received_at' => now(), 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        $waiting = $pending('RCPT-WAIT', 'pending');
        $pending('RCPT-DONE', 'posted');

        $page = $this->as('cashier')->get(route('payments.settlements.create', ['source_type' => 'loan_repayment']))->assertOk();
        $page->assertSee('value="' . $waiting . '"', false)->assertSee('RCPT-WAIT · loan LN-GS-0001 · 120.00 TZS')
            ->assertDontSee('RCPT-DONE')->assertDontSee('name="source_id" id="source_id"', false);
    }

    public function test_search_filters_offer_lists_instead_of_typed_codes(): void
    {
        DB::table('audit_logs')->insert(['tenant_id' => $this->t->id, 'actor_user_id' => $this->u['acc']->id, 'action' => 'loan.approved',
            'entity_type' => 'loan_application', 'entity_id' => 1, 'occurred_at' => now(), 'created_at' => now()]);
        $audit = $this->as('owner')->get(route('audit.index'))->assertOk();
        $audit->assertSee('<select name="action"', false)->assertSee('<option value="loan.approved">', false)
            ->assertSee('<option value="loan_application">', false)->assertSee('p5-acc (p5-acc@example.test)')
            ->assertDontSee('name="actor_user_id" class="form-control"', false);

        $this->as('owner')->get(route('savings.transactions.index'))->assertOk()
            ->assertSee('<select name="status" id="filter-status"', false)->assertSee('<option value="posted">Posted</option>', false);
        $this->as('owner')->get(route('payments.reconciliations.index'))->assertOk()->assertSee('<select name="provider"', false);
        $this->as('owner')->get(route('loans.schedules.index'))->assertOk()->assertSee('<select name="loan_id"', false);
        $this->as('owner')->get(route('loans.allocations.index'))->assertOk()
            ->assertSee('<select name="repayment_id"', false)->assertSee('<select name="loan_id"', false);
    }

    public function test_money_boxes_are_numbers_and_forms_show_example_placeholders(): void
    {
        $this->as('owner')->get(route('loans.products.create'))->assertOk()
            ->assertSee('placeholder="e.g. Business Growth Loan"', false)->assertSee('placeholder="e.g. 24"', false);
        $this->as('acc')->get(route('accounting.journals.create'))->assertOk()
            ->assertSee('placeholder="e.g. Correct misposted office rent for November"', false);
        $this->platformAdmin()->get(route('platform.reports.create'))->assertOk()
            ->assertSee('<select name="status" id="status"', false)->assertSee('data-options=', false)
            ->assertDontSee('placeholder="e.g. active, paid, pending"', false);
        $create = file_get_contents(resource_path('views/accounting/bank-reconciliations/create.blade.php'));
        $this->assertStringContainsString('type="number" step="0.0001" class="form-control font-monospace" name="statement_opening"', $create);
    }
}
