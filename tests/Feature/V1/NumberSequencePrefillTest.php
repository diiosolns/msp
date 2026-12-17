<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;

/**
 * Create forms whose code or number comes from Institution settings > Number sequences are prefilled with the
 * next number when a sequence is set up. Submitted unchanged, a fresh number is allocated on save (so two users
 * with the same prefilled form never collide); changed, the typed value is kept and the sequence is not used.
 * With no sequence set up the field is empty: the user types one, or leaves it blank to start the default sequence.
 */
final class NumberSequencePrefillTest extends MariaDbTestCase
{
    use Phase6Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase6();
    }

    private function sequence(string $entity, string $prefix, int $next = 1, int $padding = 4, int $year = 0): void
    {
        $this->as('owner')->post(route('tenant.number-sequences.store'), ['entity_type' => $entity, 'prefix' => $prefix,
            'year' => $year, 'next_number' => $next, 'padding' => $padding])->assertSessionHasNoErrors();
    }

    private function next(string $entity, int $year = 0): int
    {
        return (int) DB::table('tenant_number_sequences')->where('tenant_id', $this->t->id)
            ->where('entity_type', $entity)->where('year', $year)->value('next_number');
    }

    private function savingsProduct(string $name, string $code, string $suggested = ''): string
    {
        $this->as('owner')->post(route('savings.products.store'), ['code' => $code, 'code_suggested' => $suggested, 'name' => $name,
            'product_type' => 'voluntary', 'currency_code' => 'TZS', 'min_opening_balance' => '10000', 'min_balance' => '5000',
            'annual_interest_rate' => '3', 'interest_calculation' => 'daily_balance', 'interest_posting_frequency' => 'monthly',
            'status' => 'active'])->assertSessionHasNoErrors();

        return (string) DB::table('savings_products')->where('tenant_id', $this->t->id)->where('name', $name)->value('code');
    }

    public function test_savings_product_form_is_prefilled_and_an_unchanged_value_takes_the_sequence(): void
    {
        $this->sequence('savings_product', 'SAV-DSM-', 2);
        $this->as('owner')->get(route('savings.products.create'))->assertOk()
            ->assertSee('value="SAV-DSM-0002"', false)->assertSee('name="code_suggested" value="SAV-DSM-0002"', false)
            ->assertSee('Next number from Institution settings, Number sequences.');

        $this->assertSame('SAV-DSM-0002', $this->savingsProduct('Toto Account', 'SAV-DSM-0002', 'SAV-DSM-0002'));
        $this->assertSame(3, $this->next('savings_product'));
        // A second form opened before that save still shows 0002: submitted unchanged it takes the next free number.
        $this->assertSame('SAV-DSM-0003', $this->savingsProduct('Women Account', 'SAV-DSM-0002', 'SAV-DSM-0002'));
        // A changed value is the user's own code and leaves the sequence alone.
        $this->assertSame('MY-OWN', $this->savingsProduct('Own code', 'MY-OWN', 'SAV-DSM-0004'));
        $this->assertSame(4, $this->next('savings_product'));
        // Blank also takes the next number.
        $this->assertSame('SAV-DSM-0004', $this->savingsProduct('Blank code', ''));
    }

    public function test_without_a_sequence_the_field_is_empty_and_blank_starts_the_default(): void
    {
        $this->as('owner')->get(route('savings.products.create'))->assertOk()
            ->assertSee('placeholder="Type one, or leave blank for SP-000001"', false)->assertDontSee('code_suggested')
            ->assertSee('No number sequence is set up for savings product.');
        $this->assertSame('SAV-REG', $this->savingsProduct('Typed', 'SAV-REG'));
        $this->assertSame(0, DB::table('tenant_number_sequences')->where('tenant_id', $this->t->id)->count(), 'typing does not create a sequence');

        $this->assertSame('SP-000001', $this->savingsProduct('Default', ''));
        $this->assertSame(2, $this->next('savings_product'), 'set-up records get a year 0 (all years) default sequence');
        $this->as('owner')->get(route('savings.products.create'))->assertSee('value="SP-000002"', false);
    }

    public function test_every_numbered_create_form_is_prefilled_from_its_sequence(): void
    {
        $forms = [
            'loan_product' => ['LP/', 'loans.products.create', 'code'],
            'branch' => ['BR-', 'branches.create', 'code'],
            'cashbox' => ['TILL-', 'accounting.cashboxes.create', 'code'],
            'vendor' => ['VN-', 'accounting.vendors.create', 'vendor_code'],
            'expense_category' => ['EC-', 'accounting.expense-categories.create', 'code'],
            'payment_method' => ['PM-', 'payments.methods.create', 'code'],
            'client_group' => ['CG-', 'clients.groups.create', 'group_code'],
        ];
        foreach ($forms as $entity => [$prefix, $route, $field]) {
            $this->sequence($entity, $prefix, 7);
            $this->as('owner')->get(route($route))->assertOk()
                ->assertSee('name="' . $field . '_suggested" value="' . $prefix . '0007"', false);
        }
        $this->sequence('journal_entry', 'JE-', 3, 4, 2026);
        $this->sequence('expense', 'EX-', 9, 4, 2026);
        $this->as('acc')->get(route('accounting.journals.create'))->assertSee('name="journal_number_suggested" value="JE-0003"', false);
        $this->as('acc')->get(route('accounting.expenses.create'))->assertSee('name="expense_number_suggested" value="EX-0009"', false);
    }

    public function test_prefilled_codes_are_saved_for_branches_loan_products_cashboxes_vendors_categories_and_methods(): void
    {
        foreach (['branch' => 'BR-', 'loan_product' => 'LP/', 'cashbox' => 'TILL-', 'vendor' => 'VN-', 'expense_category' => 'EC-',
            'payment_method' => 'PM-'] as $entity => $prefix) {
            $this->sequence($entity, $prefix, 5);
        }
        $this->as('owner')->post(route('branches.store'), ['name' => 'Arusha', 'code' => 'BR-0005', 'code_suggested' => 'BR-0005'])->assertSessionHasNoErrors();
        $this->assertSame('BR-0005', DB::table('branch_offices')->where('tenant_id', $this->t->id)->where('name', 'Arusha')->value('code'));

        $this->as('owner')->post(route('loans.products.store'), ['code' => 'LP/0005', 'code_suggested' => 'LP/0005', 'name' => 'Kilimo loan',
            'currency_code' => 'TZS', 'min_principal' => '100000', 'max_principal' => '500000', 'min_term' => 1, 'max_term' => 6,
            'term_unit' => 'months', 'interest_method' => 'flat', 'annual_interest_rate' => '24', 'repayment_frequency' => 'monthly',
            'grace_period_days' => 0, 'penalty_method' => 'none', 'allow_early_repayment' => 1, 'allow_rescheduling' => 0,
            'requires_guarantor' => 0, 'requires_collateral' => 0, 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('LP/0005', DB::table('loan_products')->where('tenant_id', $this->t->id)->where('name', 'Kilimo loan')->value('code'));

        $this->as('owner')->post(route('accounting.cashboxes.store'), ['branch_id' => $this->t->branch_id, 'code' => 'TILL-0005',
            'code_suggested' => 'TILL-0005', 'name' => 'Till 5', 'gl_account_id' => $this->gl['cash'], 'opening_balance' => '0',
            'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('TILL-0005', DB::table('acc_cashboxes')->where('tenant_id', $this->t->id)->where('name', 'Till 5')->value('code'));

        $this->as('owner')->post(route('accounting.vendors.store'), ['vendor_code' => '', 'name' => 'Stationers Ltd', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->assertSame('VN-0005', DB::table('acc_vendors')->where('tenant_id', $this->t->id)->where('name', 'Stationers Ltd')->value('vendor_code'));

        $this->as('owner')->post(route('accounting.expense-categories.store'), ['code' => 'EC-0005', 'code_suggested' => 'EC-0005',
            'name' => 'Utilities', 'gl_account_id' => $this->gl['office'], 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('EC-0005', DB::table('acc_expense_categories')->where('tenant_id', $this->t->id)->where('name', 'Utilities')->value('code'));

        $this->as('owner')->post(route('payments.methods.store'), ['code' => 'PM-0005', 'code_suggested' => 'PM-0005', 'name' => 'M-Pesa',
            'method_type' => 'mobile_money', 'enabled' => 1])->assertSessionHasNoErrors();
        $this->assertSame('PM-0005', DB::table('pay_methods')->where('tenant_id', $this->t->id)->where('name', 'M-Pesa')->value('code'));

        foreach (['branch', 'loan_product', 'cashbox', 'vendor', 'expense_category', 'payment_method'] as $entity) {
            $this->assertSame(6, $this->next($entity), $entity);
        }
    }
}
