<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Accounting\BankAccountService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Finance & Accounting > Cash & Banking > Bank Accounts: register and edit a bank account through the real screens.
 * The account number is stored encrypted with a keyed hash for duplicate checks, each bank account takes its own
 * active asset GL account, and branch, currency, GL account and number are locked once reconciliations reference it.
 */
final class BankAccountRegistrationTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    private int $freeGl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase5();
        $this->freeGl = DB::table('acc_chart_of_accounts')->insertGetId(['tenant_id' => $this->t->id, 'account_code' => '1120',
            'account_name' => 'Bank — payroll account', 'account_type' => 'asset', 'normal_balance' => 'debit', 'currency_code' => 'TZS',
            'is_control_account' => false, 'allow_manual_posting' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sys_currencies')->updateOrInsert(['code' => 'TZS'], ['name' => 'Tanzanian Shilling', 'decimal_places' => 2, 'active' => true]);
        DB::table('sys_currencies')->updateOrInsert(['code' => 'USD'], ['name' => 'US Dollar', 'decimal_places' => 2, 'active' => true]);
    }

    private function payload(array $override = []): array
    {
        return $override + ['account_name' => 'Payroll account', 'bank_name' => 'CRDB Bank', 'account_number' => '0150 1234 5678 00',
            'branch_id' => $this->t->branch_id, 'currency_code' => 'TZS', 'gl_account_id' => $this->freeGl, 'status' => 'active'];
    }

    public function test_owner_and_accountant_see_register_button_and_form_with_eligible_gl_accounts_only(): void
    {
        foreach (['owner', 'acc'] as $who) {
            $this->as($who)->get(route('accounting.bank-accounts.index'))->assertOk()
                ->assertSee('Register bank account')->assertSee(route('accounting.bank-accounts.create'), false);
            $form = $this->as($who)->get(route('accounting.bank-accounts.create'))->assertOk()->assertSee('Register a bank account');
            $form->assertSee('1120 — Bank — payroll account', false);
            $form->assertDontSee('1100 — Bank — main account', false);   // already backs the fixture bank account
            $form->assertDontSee('Loan portfolio (control)', false);      // control account
            $form->assertDontSee('Share capital', false);                 // not an asset
        }
    }

    public function test_registering_stores_an_encrypted_number_links_the_gl_account_and_audits_without_the_number(): void
    {
        $this->as('acc')->post(route('accounting.bank-accounts.store'), $this->payload())
            ->assertSessionHasNoErrors()->assertRedirect();
        $row = DB::table('acc_bank_accounts')->where('tenant_id', $this->t->id)->where('gl_account_id', $this->freeGl)->first();
        $this->assertNotNull($row);
        $this->assertSame('01501234567800', Crypt::decryptString($row->account_number_encrypted));
        $this->assertSame(BankAccountService::numberHash('01501234567800'), $row->account_number_hash);
        $this->assertSame(['Payroll account', 'CRDB Bank', 'TZS', 'active', $this->t->branch_id],
            [$row->account_name, $row->bank_name, $row->currency_code, $row->status, (int) $row->branch_id]);

        $audit = DB::table('audit_logs')->where('tenant_id', $this->t->id)->where('action', 'accounting.bank_account.created')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('account_number', (string) $audit->after_values);

        $this->as('acc')->get(route('accounting.bank-accounts.show', $row->id))->assertOk()
            ->assertSee('•••• 7800')->assertDontSee('01501234567800')->assertSee(route('accounting.bank-accounts.edit', $row->id), false);
        $this->as('acc')->get(route('accounting.bank-accounts.index'))->assertSee('Payroll account')->assertSee('1120');
    }

    public function test_validation_rejects_ineligible_gl_currency_mismatch_duplicates_and_foreign_branches(): void
    {
        $as = fn () => $this->as('acc');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['gl_account_id' => $this->gl['bank']]))->assertSessionHasErrors('gl_account_id');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['gl_account_id' => $this->gl['loans']]))->assertSessionHasErrors('gl_account_id');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['gl_account_id' => $this->gl['capital']]))->assertSessionHasErrors('gl_account_id');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['currency_code' => 'USD']))->assertSessionHasErrors('gl_account_id');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['currency_code' => 'XXX']))->assertSessionHasErrors('currency_code');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['account_number' => '12<script>']))->assertSessionHasErrors('account_number');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['account_number' => '']))->assertSessionHasErrors('account_number');
        $otherBranch = DB::table('branch_offices')->where('tenant_id', $this->other->id)->value('id');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['branch_id' => $otherBranch]))->assertSessionHasErrors('branch_id');
        $this->assertSame(1, DB::table('acc_bank_accounts')->where('tenant_id', $this->t->id)->count());

        $as()->post(route('accounting.bank-accounts.store'), $this->payload())->assertSessionHasNoErrors();
        $second = DB::table('acc_chart_of_accounts')->insertGetId(['tenant_id' => $this->t->id, 'account_code' => '1130',
            'account_name' => 'Bank — reserve', 'account_type' => 'asset', 'normal_balance' => 'debit', 'currency_code' => 'TZS',
            'is_control_account' => false, 'allow_manual_posting' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['gl_account_id' => $second, 'account_number' => '01501234567800', 'bank_name' => 'crdb bank']))
            ->assertSessionHasErrors('account_number');
        $as()->post(route('accounting.bank-accounts.store'), $this->payload(['gl_account_id' => $second, 'bank_name' => 'NMB Bank']))
            ->assertSessionHasNoErrors();
    }

    public function test_branch_scoped_accountant_cannot_register_in_another_branch(): void
    {
        $this->as('b2acc')->post(route('accounting.bank-accounts.store'), $this->payload())->assertForbidden();
        $this->as('b2acc')->post(route('accounting.bank-accounts.store'), $this->payload(['branch_id' => $this->branch2]))->assertSessionHasNoErrors();
        $this->assertSame($this->branch2, (int) DB::table('acc_bank_accounts')->where('gl_account_id', $this->freeGl)->value('branch_id'));
    }

    public function test_roles_without_the_permission_and_other_institutions_are_refused(): void
    {
        foreach (['auditor', 'cashier', 'manager'] as $who) {
            $this->as($who)->get(route('accounting.bank-accounts.create'))->assertForbidden();
            $this->as($who)->post(route('accounting.bank-accounts.store'), $this->payload())->assertForbidden();
            $this->as($who)->get(route('accounting.bank-accounts.edit', $this->bankAccount))->assertForbidden();
            $this->as($who)->put(route('accounting.bank-accounts.update', $this->bankAccount), $this->payload())->assertForbidden();
        }
        $this->as('auditor')->get(route('accounting.bank-accounts.index'))->assertOk()->assertDontSee('Register bank account');
        $this->as('auditor')->get(route('accounting.bank-accounts.show', $this->bankAccount))->assertOk()
            ->assertDontSee(route('accounting.bank-accounts.edit', $this->bankAccount), false);
        $this->as('outsider')->get(route('accounting.bank-accounts.edit', $this->bankAccount))->assertNotFound();
        $this->as('outsider')->put(route('accounting.bank-accounts.update', $this->bankAccount), $this->payload())->assertNotFound();
        $this->assertSame(1, DB::table('acc_bank_accounts')->count());
    }

    public function test_edit_keeps_the_number_when_blank_and_changes_the_gl_account_before_activity(): void
    {
        $hash = DB::table('acc_bank_accounts')->where('id', $this->bankAccount)->value('account_number_hash');
        $this->as('acc')->get(route('accounting.bank-accounts.edit', $this->bankAccount))->assertOk()
            ->assertSee('Edit bank account')->assertSee('Leave blank to keep the current number.')
            ->assertSee('1100 — Bank — main account', false);   // its own GL stays selectable
        $this->as('acc')->put(route('accounting.bank-accounts.update', $this->bankAccount), $this->payload([
            'account_name' => 'Operating account (renamed)', 'bank_name' => 'Test Bank', 'account_number' => '', 'status' => 'suspended',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('accounting.bank-accounts.show', $this->bankAccount));
        $row = DB::table('acc_bank_accounts')->where('id', $this->bankAccount)->first();
        $this->assertSame(['Operating account (renamed)', 'suspended', $this->freeGl, $hash],
            [$row->account_name, $row->status, (int) $row->gl_account_id, $row->account_number_hash]);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'accounting.bank_account.updated')->where('entity_id', $this->bankAccount)->exists());
    }

    public function test_branch_currency_gl_and_number_are_locked_once_a_reconciliation_references_the_account(): void
    {
        DB::table('acc_bank_reconciliations')->insert(['tenant_id' => $this->t->id, 'bank_account_id' => $this->bankAccount,
            'period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'statement_opening' => 0, 'statement_closing' => 0,
            'ledger_closing' => 0, 'difference' => 0, 'status' => 'draft', 'prepared_by' => $this->u['acc']->id,
            'created_at' => now(), 'updated_at' => now()]);
        $base = ['account_name' => 'Operating account', 'bank_name' => 'Test Bank', 'account_number' => '', 'branch_id' => $this->t->branch_id,
            'currency_code' => 'TZS', 'gl_account_id' => $this->gl['bank'], 'status' => 'active'];
        $this->as('acc')->get(route('accounting.bank-accounts.edit', $this->bankAccount))->assertOk()
            ->assertSee('Locked: reconciliations or settlements reference this account.');
        $this->as('acc')->put(route('accounting.bank-accounts.update', $this->bankAccount), ['gl_account_id' => $this->freeGl] + $base)
            ->assertSessionHasErrors('gl_account_id');
        $this->as('owner')->put(route('accounting.bank-accounts.update', $this->bankAccount), ['branch_id' => $this->branch2] + $base)
            ->assertSessionHasErrors('branch_id');
        $this->as('acc')->put(route('accounting.bank-accounts.update', $this->bankAccount), ['account_number' => '999888777'] + $base)
            ->assertSessionHasErrors('account_number');
        $this->as('acc')->put(route('accounting.bank-accounts.update', $this->bankAccount), ['account_name' => 'Ops (renamed)', 'status' => 'inactive'] + $base)
            ->assertSessionHasNoErrors();
        $this->assertSame(['Ops (renamed)', 'inactive', $this->gl['bank']],
            array_values((array) DB::table('acc_bank_accounts')->where('id', $this->bankAccount)->first(['account_name', 'status', 'gl_account_id'])));
    }

    public function test_without_platform_currencies_the_institution_currency_is_offered(): void
    {
        DB::table('sys_currencies')->delete();
        $this->as('acc')->get(route('accounting.bank-accounts.create'))->assertOk()->assertSee('<option value="TZS"', false);
        $this->as('acc')->post(route('accounting.bank-accounts.store'), $this->payload())->assertSessionHasNoErrors();
        $this->as('acc')->post(route('accounting.bank-accounts.store'), $this->payload(['currency_code' => 'USD', 'bank_name' => 'NMB']))
            ->assertSessionHasErrors('currency_code');
    }

    public function test_new_permission_codes_are_in_the_catalogue_and_default_roles(): void
    {
        foreach (['accounting.bank_accounts.create', 'accounting.bank_accounts.update'] as $code) {
            $this->assertTrue(DB::table('sys_permissions')->where('code', $code)->exists(), $code);
            $roles = DB::table('sys_role_permissions as rp')->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->join('sys_roles as r', 'r.id', '=', 'rp.role_id')->where('r.tenant_id', $this->t->id)->where('p.code', $code)
                ->pluck('r.name')->all();
            sort($roles);
            $this->assertSame(['Accountant', 'Institution Owner'], $roles, $code);
        }
    }
}
