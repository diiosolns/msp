<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Support\FormOptions;
use Illuminate\Support\Facades\DB;

/**
 * Guided selects instead of typed codes, accounting and savings: GL mappings (tenant and platform screens), the
 * currency selects of the accounting forms and the savings product form. Each form lists the values the system
 * recognises with readable labels, the server refuses anything else, and a value saved before the list existed is
 * kept when the record is edited.
 */
final class GuidedSelectAccountingSavingsTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    private int $loanProduct;
    private int $savingsProductId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase7();
        DB::table('sys_currencies')->updateOrInsert(['code' => 'TZS'], ['name' => 'Tanzanian Shilling', 'decimal_places' => 2, 'active' => true]);
        DB::table('sys_currencies')->updateOrInsert(['code' => 'USD'], ['name' => 'US Dollar', 'decimal_places' => 2, 'active' => true]);
        $this->loanProduct = $this->lendingProduct();
        $this->savingsProductId = $this->savingsProduct(['code' => 'SAV-REG', 'name' => 'Regular savings']);
    }

    private function mapping(array $override = []): array
    {
        return $override + ['source_event' => 'loan.write_off', 'product_type' => '', 'debit_account_id' => $this->gl['office'],
            'credit_account_id' => $this->gl['loans'], 'debit_source' => 'mapped', 'credit_source' => 'mapped', 'active' => 1];
    }

    public function test_gl_mapping_form_offers_every_posting_event_with_labels_and_products_by_type(): void
    {
        $form = $this->as('owner')->get(route('accounting.mappings.create'))->assertOk();
        foreach (FormOptions::glSourceEvents() as $event => $label) {
            $form->assertSee('value="' . $event . '"', false)->assertSee($label);
        }
        $form->assertSee('<optgroup label="Loans">', false)->assertSee('<optgroup label="Opening balances">', false)
            ->assertSee('All products (general rule)')->assertSee('Loan products')->assertSee('Savings products')
            ->assertSee('data-product-type="savings"', false)->assertSee('SAV-REG — Regular savings')
            ->assertSee("The payment channel's account")->assertSee("The expense category's GL account")
            ->assertDontSee('e.g. loan.repayment.posted')->assertDontSee('Configuration JSON')
            ->assertSee('data-searchable', false);
    }

    public function test_gl_mapping_saves_listed_values_and_builds_the_configuration_the_engine_reads(): void
    {
        $this->as('owner')->post(route('accounting.mappings.store'), $this->mapping([
            'product_type' => 'savings', 'product_id' => $this->savingsProductId, 'source_event' => 'savings.deposit',
            'debit_source' => 'channel', 'credit_account_id' => $this->gl['savings'], 'debit_account_id' => $this->gl['cash']]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $row = DB::table('acc_gl_mappings')->where('tenant_id', $this->t->id)->where('product_id', $this->savingsProductId)->first();
        $this->assertSame(['savings.deposit', 'savings'], [$row->source_event, $row->product_type]);
        $this->assertSame(['debit' => 'channel'], json_decode($row->configuration, true));

        // Both sides mapped: no configuration is stored.
        $this->as('owner')->post(route('accounting.mappings.store'), $this->mapping(['source_event' => 'legacy.opening.savings']))->assertSessionHasNoErrors();
        $plain = DB::table('acc_gl_mappings')->where('tenant_id', $this->t->id)->where('source_event', 'legacy.opening.savings')->first();
        $this->assertNull($plain->configuration);
        $this->assertNull($plain->product_type);

        // The edit form shows the stored sources as selected choices.
        $this->as('owner')->get(route('accounting.mappings.edit', $row->id))->assertOk()
            ->assertSee('<option value="channel" selected>', false);
    }

    public function test_gl_mapping_refuses_unknown_events_types_and_products_of_another_type_or_institution(): void
    {
        $post = fn (array $o) => $this->as('owner')->post(route('accounting.mappings.store'), $this->mapping($o));
        $post(['source_event' => 'loan.repayment.posted'])->assertSessionHasErrors('source_event');
        $post(['product_type' => 'insurance'])->assertSessionHasErrors('product_type');
        $post(['product_type' => '', 'product_id' => $this->loanProduct])->assertSessionHasErrors('product_id');
        $post(['product_type' => 'savings', 'product_id' => $this->loanProduct + 100000])->assertSessionHasErrors('product_id');
        $foreign = DB::table('savings_products')->insertGetId(['tenant_id' => $this->other->id, 'code' => 'X-SAV', 'name' => 'Other',
            'product_type' => 'voluntary', 'currency_code' => 'TZS', 'min_opening_balance' => 0, 'min_balance' => 0, 'annual_interest_rate' => 0,
            'interest_calculation' => 'none', 'interest_posting_frequency' => 'monthly', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $post(['product_type' => 'savings', 'product_id' => $foreign])->assertSessionHasErrors('product_id');
        $post(['debit_source' => 'anything'])->assertSessionHasErrors('debit_source');
        $post(['credit_source' => 'expense_category'])->assertSessionHasErrors('credit_source');
    }

    public function test_editing_a_mapping_keeps_an_old_event_and_other_configuration_keys(): void
    {
        $id = DB::table('acc_gl_mappings')->insertGetId(['tenant_id' => $this->t->id, 'source_event' => 'legacy.custom_event', 'product_type' => null,
            'product_id' => null, 'debit_account_id' => $this->gl['office'], 'credit_account_id' => $this->gl['bank'],
            'configuration' => json_encode(['credit' => 'channel', 'description' => 'Imported']), 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->as('owner')->get(route('accounting.mappings.edit', $id))->assertOk()->assertSee('(old value: legacy.custom_event)');
        $this->as('owner')->put(route('accounting.mappings.update', $id), $this->mapping(['source_event' => 'legacy.custom_event',
            'debit_account_id' => $this->gl['office'], 'credit_account_id' => $this->gl['bank'], 'credit_source' => 'channel']))
            ->assertSessionHasNoErrors();
        $row = DB::table('acc_gl_mappings')->where('id', $id)->first();
        $this->assertSame('legacy.custom_event', $row->source_event);
        $this->assertSame(['description' => 'Imported', 'credit' => 'channel'], json_decode($row->configuration, true));
    }

    public function test_platform_gl_mapping_form_uses_the_same_lists(): void
    {
        $admin = $this->user('form-admin', true);
        $this->actingAs($admin);
        $page = $this->get(route('platform.tenants.accounting.operations', $this->t->id))->assertOk();
        $page->assertSee('Loan disbursed (principal paid out)')->assertSee('All products (general rule)')->assertSee('SAV-REG — Regular savings')
            ->assertSee('Recovery on a written-off loan');
        $this->post(route('platform.tenants.accounting.mappings.store', $this->t->id), ['source_event' => 'loan.disbursed',
            'debit_account_id' => $this->gl['loans'], 'credit_account_id' => $this->gl['cash']])->assertSessionHasErrors('source_event');
        $this->post(route('platform.tenants.accounting.mappings.store', $this->t->id), ['source_event' => 'loan.recovery',
            'product_type' => 'loan', 'product_id' => $this->loanProduct, 'debit_account_id' => $this->gl['cash'],
            'credit_account_id' => $this->gl['interest'], 'active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('acc_gl_mappings')->where('tenant_id', $this->t->id)->where('source_event', 'loan.recovery')
            ->where('product_type', 'loan')->where('product_id', $this->loanProduct)->exists());
    }

    public function test_accounting_currency_fields_are_selects_and_refuse_unknown_codes(): void
    {
        $this->as('owner')->get(route('accounting.chart-of-accounts.create'))->assertOk()
            ->assertSee('TZS — Tanzanian Shilling')->assertSee('Multi-currency (no fixed currency)');
        $this->as('owner')->get(route('accounting.expenses.create'))->assertOk()->assertSee('USD — US Dollar');
        $this->as('acc')->get(route('accounting.journals.create'))->assertOk()->assertSee('TZS — Tanzanian Shilling');
        $base = ['account_name' => 'Petty cash', 'account_type' => 'asset', 'normal_balance' => 'debit', 'status' => 'active'];
        $this->as('owner')->post(route('accounting.chart-of-accounts.store'), $base + ['account_code' => '1010', 'currency_code' => 'XYZ'])
            ->assertSessionHasErrors('currency_code');
        $this->as('owner')->post(route('accounting.chart-of-accounts.store'), $base + ['account_code' => '1010', 'currency_code' => 'USD'])
            ->assertSessionHasNoErrors();
        $this->as('owner')->post(route('accounting.chart-of-accounts.store'), $base + ['account_code' => '1011', 'currency_code' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull(DB::table('acc_chart_of_accounts')->where('tenant_id', $this->t->id)->where('account_code', '1011')->value('currency_code'));
    }

    public function test_savings_product_form_lists_types_currencies_and_interest_terms(): void
    {
        $this->allow($this->u['manager'], 'savings.products.create');
        $form = $this->as('manager')->get(route('savings.products.create'))->assertOk();
        foreach (FormOptions::savingsProductTypes() + FormOptions::savingsInterestCalculations() + FormOptions::savingsPostingFrequencies() as $value => $label) {
            $form->assertSee('value="' . $value . '"', false)->assertSee($label);
        }
        $form->assertSee('TZS — Tanzanian Shilling')->assertSee('placeholder="Type one, or leave blank for SP-000001"', false)->assertSee('placeholder="e.g. 10000"', false);
        $this->assertSame(['Voluntary Savings', 'Mandatory Savings', 'Fixed Deposit', 'Recurring Savings', 'Goal-Based Savings', 'Group Savings'],
            array_values(FormOptions::savingsProductTypes()));
    }

    public function test_savings_product_refuses_unlisted_values_and_keeps_an_old_type_on_edit(): void
    {
        $this->allow($this->u['manager'], 'savings.products.create');
        $this->allow($this->u['manager'], 'savings.products.update');
        $payload = ['code' => 'SAV-FD', 'name' => 'Fixed deposit 12m', 'product_type' => 'fixed_deposit', 'currency_code' => 'TZS',
            'min_opening_balance' => '100000', 'min_balance' => '100000', 'annual_interest_rate' => '8', 'interest_calculation' => 'daily_balance',
            'interest_posting_frequency' => 'quarterly', 'status' => 'active'];
        $this->as('manager')->post(route('savings.products.store'), ['product_type' => 'Regular'] + $payload)->assertSessionHasErrors('product_type');
        $this->as('manager')->post(route('savings.products.store'), ['currency_code' => 'ABC'] + $payload)->assertSessionHasErrors('currency_code');
        $this->as('manager')->post(route('savings.products.store'), ['interest_posting_frequency' => 'weekly'] + $payload)
            ->assertSessionHasErrors('interest_posting_frequency');
        $this->as('manager')->post(route('savings.products.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('fixed_deposit', DB::table('savings_products')->where('tenant_id', $this->t->id)->where('code', 'SAV-FD')->value('product_type'));
        $this->as('manager')->get(route('savings.products.index'))->assertSee('Fixed Deposit');

        $legacy = $this->savingsProduct(['code' => 'SAV-OLD', 'product_type' => 'Ordinary']);
        $this->as('manager')->get(route('savings.products.edit', $legacy))->assertOk()->assertSee('(old value: Ordinary)');
        $this->as('manager')->put(route('savings.products.update', $legacy), ['code' => 'SAV-OLD', 'product_type' => 'Ordinary'] + $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame('Ordinary', DB::table('savings_products')->where('id', $legacy)->value('product_type'));
    }
}
