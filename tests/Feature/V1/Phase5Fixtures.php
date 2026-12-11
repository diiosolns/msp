<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fixtures for Phase 5 payments, ledger and reconciliation tests (disposable msp_test database only).
 *
 * Structure only: institution, two branches, staff from the seeded roles, a chart of accounts, fiscal periods
 * (January to April 2026), GL mappings, a bank account and a provider integration. Every journal that moves a
 * balance is created and posted through the HTTP maker/checker workflow (postJournal), and settled payments are
 * created either through the settlement screens or, for provider-statement fixtures, as completed provider
 * payments in this throw-away database (completedPayment).
 */
trait Phase5Fixtures
{
    use Phase4Fixtures {
        Phase4Fixtures::as as asPhase4;
    }

    protected array $gl = [];
    protected int $branch2;
    protected int $bankAccount;
    protected int $integration;
    protected string $secret;
    protected object $other;

    protected function bootPhase5(): void
    {
        $this->t = $this->tenant('P5');
        $this->seedAccessCatalogue();
        $this->branch2 = DB::table('branch_offices')->insertGetId(['tenant_id' => $this->t->id, 'code' => 'P5-B2', 'name' => 'P5 Branch Two',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $b2 = (object) ['id' => $this->t->id, 'branch_id' => $this->branch2];
        $this->u = [
            'owner' => $this->t->owner,
            'acc' => $this->staff($this->t, 'p5-acc', 'Accountant'),
            'acc2' => $this->staff($this->t, 'p5-acc2', 'Accountant'),
            'manager' => $this->staff($this->t, 'p5-manager', 'Branch Manager'),
            'cashier' => $this->staff($this->t, 'p5-cashier', 'Cashier'),
            'auditor' => $this->staff($this->t, 'p5-auditor', 'Institution Auditor'),
            'b2acc' => $this->staff($b2, 'p5-b2acc', 'Accountant'),
            'b2manager' => $this->staff($b2, 'p5-b2manager', 'Branch Manager'),
        ];
        $this->other = $this->tenant('P5X');
        $this->u['outsider'] = $this->other->owner;

        $year = DB::table('acc_fiscal_years')->insertGetId(['tenant_id' => $this->t->id, 'name' => 'FY2026', 'start_date' => '2026-01-01',
            'end_date' => '2026-12-31', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([1, 2, 3, 4] as $m) {
            $start = sprintf('2026-%02d-01', $m);
            DB::table('acc_fiscal_periods')->insert(['tenant_id' => $this->t->id, 'fiscal_year_id' => $year, 'period_number' => $m,
                'start_date' => $start, 'end_date' => date('Y-m-t', strtotime($start)), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([
            'bank' => ['1100', 'Bank — main account', 'asset', 'debit', false, true],
            'cash' => ['1000', 'Cash in hand', 'asset', 'debit', false, true],
            'momo' => ['1150', 'Mobile money clearing', 'asset', 'debit', false, false],
            'loans' => ['1300', 'Loan portfolio (control)', 'asset', 'debit', true, false],
            'capital' => ['3000', 'Share capital', 'equity', 'credit', false, true],
            'charges' => ['6100', 'Bank charges', 'expense', 'debit', false, true],
            'interest' => ['4200', 'Interest income on deposits', 'income', 'credit', false, true],
            'fees' => ['6200', 'Provider fees', 'expense', 'debit', false, true],
            'office' => ['6300', 'Office expenses', 'expense', 'debit', false, true],
            'savings' => ['2100', 'Client savings (control)', 'liability', 'credit', true, false],
        ] as $key => [$code, $name, $type, $normal, $control, $manual]) {
            $this->gl[$key] = DB::table('acc_chart_of_accounts')->insertGetId(['tenant_id' => $this->t->id, 'account_code' => $code,
                'account_name' => $name, 'account_type' => $type, 'normal_balance' => $normal, 'currency_code' => 'TZS',
                'is_control_account' => $control, 'allow_manual_posting' => $manual, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([
            ['loan.repayment', 'cash', 'loans', ['debit' => 'channel']],
            ['savings.deposit', 'cash', 'savings', ['debit' => 'channel']],
            ['payment.refund', 'loans', 'cash', ['credit' => 'channel']],
            ['expense.payment', 'office', 'bank', ['debit' => 'expense_category', 'credit' => 'channel']],
            ['bank.fee', 'charges', 'bank', ['credit' => 'channel']],
            ['bank.interest', 'bank', 'interest', ['debit' => 'channel']],
            ['payment.provider_fee', 'fees', 'momo', ['credit' => 'channel']],
        ] as [$event, $debit, $credit, $config]) {
            DB::table('acc_gl_mappings')->insert(['tenant_id' => $this->t->id, 'source_event' => $event, 'product_type' => null, 'product_id' => null,
                'debit_account_id' => $this->gl[$debit], 'credit_account_id' => $this->gl[$credit], 'configuration' => json_encode($config),
                'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->bankAccount = DB::table('acc_bank_accounts')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id,
            'account_name' => 'Operating account', 'bank_name' => 'Test Bank', 'account_number_encrypted' => Crypt::encryptString('000111222'),
            'account_number_hash' => hash('sha256', '000111222'), 'currency_code' => 'TZS', 'gl_account_id' => $this->gl['bank'],
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->secret = Str::random(40);
        $this->integration = DB::table('tenant_integrations')->insertGetId(['tenant_id' => $this->t->id, 'provider' => 'testpay',
            'integration_type' => 'payment', 'display_name' => 'TestPay collections',
            'encrypted_credentials' => Crypt::encryptString(json_encode(['webhook_secret' => $this->secret])),
            'configuration' => json_encode(['clearing_gl_account_id' => $this->gl['momo']]), 'status' => 'active',
            'webhook_key' => Str::random(48), 'created_at' => now(), 'updated_at' => now()]);
        config(['settlement.adapters.testpay' => \Tests\Support\TestProviderAdapter::class]);
    }

    protected function as(string $who): static
    {
        if ($who === 'outsider') {
            app(\App\Services\Access\PermissionResolver::class)->forget();
            $this->flushSession();
            return $this->asMember($this->u['outsider'], $this->other->id);
        }
        return $this->asPhase4($who);
    }

    /** Manual journal through the HTTP workflow: acc drafts and submits, acc2 approves and posts. */
    protected function postJournal(string $date, array $lines, string $number, ?int $branch = null): int
    {
        $this->as('acc')->post(route('accounting.journals.store'), [
            'branch_id' => $branch ?? $this->t->branch_id, 'journal_number' => $number, 'posting_date' => $date, 'document_date' => $date,
            'description' => 'Fixture journal ' . $number, 'currency_code' => 'TZS', 'exchange_rate' => '1',
            'lines' => array_map(fn ($l) => ['account_id' => $this->gl[$l[0]], 'debit' => $l[1], 'credit' => $l[2], 'description' => $number], $lines),
        ])->assertSessionHasNoErrors();
        $id = (int) DB::table('acc_journal_entries')->where('tenant_id', $this->t->id)->where('journal_number', $number)->value('id');
        $this->assertGreaterThan(0, $id, "journal {$number} not created");
        $this->approveAndPost($id);
        return $id;
    }

    /** Submit (acc) and approve-and-post (acc2) an existing draft journal. */
    protected function approveAndPost(int $journalId): void
    {
        $this->as('acc')->post(route('accounting.journals.submit', $journalId), ['assigned_to' => $this->u['acc2']->id])->assertSessionHasNoErrors();
        $this->as('acc2')->post(route('accounting.journals.post', $journalId))->assertSessionHasNoErrors();
        $this->assertSame('posted', DB::table('acc_journal_entries')->where('id', $journalId)->value('status'), "journal {$journalId} not posted");
    }

    /** A provider payment that the provider already settled (test database fixture for statement matching). */
    protected function completedPayment(string $amount, string $reference, string $completedAt, array $extra = []): int
    {
        $uuid = (string) Str::uuid();
        return DB::table('pay_transactions')->insertGetId($extra + ['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'uuid' => $uuid,
            'transaction_number' => 'PAY-FX-' . Str::upper(Str::random(8)), 'provider' => 'testpay', 'provider_reference' => $reference,
            'direction' => 'inbound', 'purpose' => 'loan_repayment', 'amount' => $amount, 'currency_code' => 'TZS', 'fee_amount' => '0',
            'status' => 'completed', 'integration_id' => $this->integration, 'initiated_at' => $completedAt, 'completed_at' => $completedAt,
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** Provider statement in the full format; times in Africa/Dar_es_Salaam. */
    protected function statement(array $rows): string
    {
        $out = "reference,transaction_time,type,direction,currency,gross_amount,fee_amount,net_amount,external_id\n";
        foreach ($rows as $r) {
            $r += ['type' => 'payment', 'direction' => 'inbound', 'currency' => 'TZS', 'fee' => '0.0000', 'ext' => ''];
            $net = $r['net'] ?? \App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::sub($r['gross'], $r['fee']));
            $out .= implode(',', [$r['ref'], $r['time'], $r['type'], $r['direction'], $r['currency'], $r['gross'], $r['fee'], $net, $r['ext']]) . "\n";
        }
        return $out;
    }

    /** Prepares a provider reconciliation through the screen and returns its id. */
    protected function prepareProvider(string $who, string $statement, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->as($who)->post(route('payments.reconciliations.store'), $overrides + [
            'integration_id' => $this->integration, 'branch_id' => $this->t->branch_id, 'currency_code' => 'TZS', 'direction' => 'inbound',
            'window_start' => '2026-02-01 00:00:00', 'window_end' => '2026-02-02 00:00:00', 'statement_timezone' => 'Africa/Dar_es_Salaam',
            'cutoff_grace_minutes' => 60, 'source_evidence' => 'TestPay settlement report, fixture', 'statement_lines' => $statement,
        ]);
    }

    protected function lastId(string $table): int
    {
        return (int) DB::table($table)->where('tenant_id', $this->t->id)->max('id');
    }

    protected function lock(string $table, int $id): int
    {
        return (int) DB::table($table)->where('id', $id)->value('lock_version');
    }
}
