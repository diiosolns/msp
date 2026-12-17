<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Tenancy\ReferenceNumberGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Institution settings > Number sequences drive every business reference: clients, client groups, loan
 * applications, loans, payments (settlements), journal entries (manual and system) and expenses. Allocation is
 * atomic per institution, entity and year and moves "Next number" on. When no sequence is configured for the
 * entity and year, one is created automatically (default prefix, 6 digits; or the previous year's settings).
 */
final class NumberSequenceUsageTest extends MariaDbTestCase
{
    use Phase6Fixtures;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase6();
        $this->category = DB::table('acc_expense_categories')->insertGetId(['tenant_id' => $this->t->id, 'code' => 'OFFICE',
            'name' => 'Office', 'gl_account_id' => $this->gl['office'], 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sequence(string $entity, string $prefix, int $next = 1, int $padding = 6, int $year = 2026): void
    {
        $this->as('owner')->post(route('tenant.number-sequences.store'), ['entity_type' => $entity, 'prefix' => $prefix,
            'year' => $year, 'next_number' => $next, 'padding' => $padding])->assertSessionHasNoErrors();
    }

    private function next(string $entity, int $year = 2026): int
    {
        return (int) DB::table('tenant_number_sequences')->where('tenant_id', $this->t->id)
            ->where('entity_type', $entity)->where('year', $year)->value('next_number');
    }

    private function registerClient(string $first = 'Neema'): string
    {
        $this->as('owner')->post(route('clients.store'), ['branch_id' => $this->t->branch_id, 'client_type' => 'individual',
            'first_name' => $first, 'last_name' => 'Mteja', 'phone' => '+255711000111'])->assertSessionHasNoErrors();

        return (string) DB::table('client_profiles')->where('tenant_id', $this->t->id)->where('first_name', $first)->value('client_number');
    }

    private function createGroup(string $name, string $code = ''): string
    {
        $this->as('owner')->post(route('clients.groups.store'), ['branch_id' => $this->t->branch_id, 'group_code' => $code,
            'name' => $name, 'status' => 'active'])->assertSessionHasNoErrors();

        return (string) DB::table('client_groups')->where('tenant_id', $this->t->id)->where('name', $name)->value('group_code');
    }

    private function recordExpense(string $description, string $number = ''): string
    {
        $this->as('acc')->post(route('accounting.expenses.store'), ['branch_id' => $this->t->branch_id, 'expense_number' => $number,
            'category_id' => $this->category, 'description' => $description, 'expense_date' => '2026-02-02',
            'amount' => '125000', 'currency_code' => 'TZS', 'tax_amount' => '0'])->assertSessionHasNoErrors();

        return (string) DB::table('acc_expenses')->where('tenant_id', $this->t->id)->where('description', $description)->value('expense_number');
    }

    private function draftJournal(string $description, string $number = ''): string
    {
        $this->as('acc')->post(route('accounting.journals.store'), ['branch_id' => $this->t->branch_id, 'journal_number' => $number,
            'posting_date' => '2026-02-02', 'document_date' => '2026-02-02', 'description' => $description, 'currency_code' => 'TZS',
            'exchange_rate' => '1', 'lines' => [['account_id' => $this->gl['bank'], 'debit' => '1000', 'credit' => '0'],
                ['account_id' => $this->gl['capital'], 'debit' => '0', 'credit' => '1000']]])->assertSessionHasNoErrors();

        return (string) DB::table('acc_journal_entries')->where('tenant_id', $this->t->id)->where('description', $description)->value('journal_number');
    }

    public function test_configured_sequences_number_clients_groups_expenses_and_journals_and_advance_next_number(): void
    {
        $this->sequence('client', 'CL-');
        $this->sequence('client_group', 'CG-', 7, 4);
        $this->sequence('expense', 'EX-', 23);
        $this->sequence('journal_entry', 'JE-');

        $this->assertSame('CL-000001', $this->registerClient('Neema'));
        $this->assertSame('CL-000002', $this->registerClient('Baraka'));
        $this->assertSame('CG-0007', $this->createGroup('Umoja women'));
        $this->assertSame('EX-000023', $this->recordExpense('Internet for February'));
        $this->assertSame('JE-000001', $this->draftJournal('Capital injection'));

        $this->assertSame([3, 8, 24, 2], [$this->next('client'), $this->next('client_group'), $this->next('expense'), $this->next('journal_entry')]);
        $this->as('owner')->get(route('tenant.number-sequences.index'))->assertOk()
            ->assertSeeInOrder(['Client', 'CL-', '2026', '3'], false);
    }

    public function test_loan_applications_loans_payments_and_system_journals_use_their_sequences(): void
    {
        $this->sequence('loan_application', 'LA-');
        $this->sequence('loan', 'LN-', 100);
        $this->sequence('payment', 'PY-', 1, 5);
        $this->sequence('journal_entry', 'JE-', 50);

        [$app, $loan] = $this->approvedLoan();
        $this->assertSame('LA-000001', DB::table('loan_applications')->where('id', $app)->value('application_number'));
        $this->assertSame('LN-000100', DB::table('loan_accounts')->where('id', $loan)->value('loan_number'));

        $disbursement = $this->disburse($loan);
        $payment = DB::table('pay_transactions')->where('tenant_id', $this->t->id)->where('settlement_key', 'loan_disbursement:' . $disbursement)->first();
        $this->assertSame('PY-00001', $payment->transaction_number);
        $journal = DB::table('acc_journal_entries')->where('tenant_id', $this->t->id)->where('source_module', '!=', 'manual')
            ->orderBy('id')->value('journal_number');
        $this->assertSame('JE-000050', $journal, 'system (domain) journals are numbered from the journal entry sequence');
    }

    public function test_without_a_configured_sequence_a_default_one_is_created_and_used(): void
    {
        $this->assertSame(0, DB::table('tenant_number_sequences')->where('tenant_id', $this->t->id)->count());
        $this->as('owner')->get(route('clients.groups.create'))->assertOk()->assertSee('Type one, or leave blank for CG-000001');

        $this->assertSame('CL-000001', $this->registerClient('Neema'));
        $this->assertSame('CG-000001', $this->createGroup('Umoja'));
        $this->assertSame('EX-000001', $this->recordExpense('Stationery'));
        $this->assertSame('JE-000001', $this->draftJournal('Opening cash'));

        $row = DB::table('tenant_number_sequences')->where('tenant_id', $this->t->id)->where('entity_type', 'client')->first();
        $this->assertSame(['CL-', 2026, 2, 6], [$row->prefix, (int) $row->year, (int) $row->next_number, (int) $row->padding]);
        // The auto-created sequences are listed and editable like any other.
        $this->as('owner')->get(route('tenant.number-sequences.index'))->assertOk()->assertSee('CG-')->assertSee('EX-')->assertSee('JE-');
        $this->as('owner')->put(route('tenant.number-sequences.update', $row->id), ['entity_type' => 'client', 'prefix' => 'MTJ/',
            'year' => 2026, 'next_number' => 500, 'padding' => 4])->assertSessionHasNoErrors();
        $this->assertSame('MTJ/0500', $this->registerClient('Baraka'));
    }

    public function test_new_year_inherits_previous_settings_and_year_zero_applies_to_every_year(): void
    {
        // A prefix that carries the year restarts at 1 with the new year in it.
        $this->sequence('client', 'CL-2025-', 41, 4, 2025);
        $this->assertSame('CL-2026-0001', $this->registerClient('Neema'));
        // A prefix without the year continues where the previous year stopped, so numbers stay unique.
        $this->sequence('client_group', 'GRP-', 12, 3, 2025);
        $this->assertSame('GRP-012', $this->createGroup('Umoja'));
        $this->assertSame(13, $this->next('client_group'));
        // Year 0 is one running sequence for all years; the year's own sequence wins when both exist.
        $this->sequence('expense', 'EXP-', 9, 3, 0);
        $this->assertSame('EXP-009', $this->recordExpense('Water bill'));
        $this->assertSame(10, $this->next('expense', 0));
        $this->assertSame(0, $this->next('expense'), 'no 2026 expense sequence was created');
    }

    public function test_numbers_already_used_are_skipped_and_typed_overrides_still_work(): void
    {
        $this->sequence('client_group', 'CG-');
        $this->assertSame('CG-000001', $this->createGroup('Typed by hand', 'CG-000001'), 'a typed code is kept');
        $this->assertSame(1, $this->next('client_group'), 'a typed code does not consume the sequence');
        $this->assertSame('CG-000002', $this->createGroup('Automatic'), 'the used number is skipped');
        $this->assertSame(3, $this->next('client_group'));

        // Editing with a blank code keeps the current one.
        $group = DB::table('client_groups')->where('tenant_id', $this->t->id)->where('name', 'Automatic')->first();
        $this->as('owner')->put(route('clients.groups.update', $group->id), ['branch_id' => $this->t->branch_id, 'group_code' => '',
            'name' => 'Automatic renamed', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('CG-000002', DB::table('client_groups')->where('id', $group->id)->value('group_code'));

        $this->assertSame('MANUAL-1', $this->draftJournal('Typed journal', 'MANUAL-1'));
        $this->assertSame('JE-000001', $this->draftJournal('Automatic journal'));
    }

    public function test_sequences_are_kept_per_institution(): void
    {
        $this->sequence('client', 'CL-', 10);
        $this->assertSame('CL-000010', $this->registerClient('Neema'));

        $generator = app(ReferenceNumberGenerator::class);
        $this->assertSame('CL-000001', $generator->next($this->other->id, 'client'));
        $this->assertSame('CL-000011', $generator->next($this->t->id, 'client'));
        $this->assertSame('CL-000002', $generator->next($this->other->id, 'client', Carbon::parse('2026-06-30')));
        $this->assertSame(12, $this->next('client'));
    }
}
