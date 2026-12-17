<?php

namespace App\Services\Accounting;

use App\Support\Money\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Domain (system-sourced) journals built from the institution's GL mappings.
 *
 * A domain journal is created as a DRAFT by an authenticated maker holding accounting.journals.create and then
 * goes through the same submit / approve / post workflow, fiscal-period checks and balance updates as a manual
 * journal (JournalWorkflowService). Nothing here posts balances.
 *
 * Mapping resolution: acc_gl_mappings for (tenant, source_event, active), most specific first:
 * product_type + product_id, then product_type only, then generic. Two candidates at the same level are refused
 * as ambiguous. A mapping's configuration may replace one side with an account supplied by the source record:
 * {"debit":"channel"} uses the settlement channel account (cashbox, bank account or provider clearing account),
 * {"debit":"expense_category"} the expense category's GL account. Amounts are exact four-decimal strings.
 */
final class DomainJournalService
{
    /** source_module values the posting engine accepts besides manual journals and reversal drafts. */
    public const MODULES = ['settlement', 'bank_reconciliation', 'payment_reconciliation', 'loans', 'savings'];

    public function __construct(
        private readonly BankingAccess $access,
        private readonly JournalService $journals,
        private readonly JournalWorkflowAccess $workflow,
    ) {}

    /**
     * @param array{source_module:string, source_type:string, source_id:int, event:string, branch_id:int,
     *   amount:string, currency:string, posting_date:string, description:string, product_type?:?string,
     *   product_id?:?int, overrides?:array<string,int>, client_id?:?int, loan_id?:?int, prefix?:string,
     *   components?:list<array{event:string,amount:string}>} $spec
     *
     * components (Phase 6): one record can need several mappings, e.g. a loan repayment split into principal, interest,
     * fees and penalty, or a disbursement with withheld fees. Each component resolves its own mapping; lines on the
     * same account and side are combined. The journal total is the sum of the components and must equal 'amount'.
     * The resolved line set is stored in domain_lines and re-checked when the journal is posted.
     */
    public function draft(array $spec): int
    {
        abort_unless(extension_loaded('bcmath'), 503, 'PHP BCMath extension is required for exact financial arithmetic.');
        $this->workflow->assertWriter();
        abort_unless(in_array($spec['source_module'], self::MODULES, true), 422, 'Unsupported domain journal source.');
        $tenant = $this->access->tenantId();
        $this->access->assertBranch((int) $spec['branch_id']);
        if (!Decimal::isValid($spec['amount']) || !Decimal::isPositive($spec['amount'])) {
            throw ValidationException::withMessages(['amount' => 'A positive amount with at most four decimals is required.']);
        }
        $amount = Decimal::fmt($spec['amount']);
        $currency = strtoupper($spec['currency']);
        $base = strtoupper((string) DB::table('tenant_institutions')->where('id', $tenant)->value('currency_code'));
        if ($base !== '' && $currency !== $base) {
            throw ValidationException::withMessages(['currency' => 'Domain journals in a currency other than the institution base currency need an approved exchange-rate source, which V1 does not have.']);
        }
        $this->journals->assertOpenPeriod($tenant, $spec['posting_date']);

        $components = $spec['components'] ?? [['event' => $spec['event'], 'amount' => $amount]];
        $sum = '0';
        foreach ($components as $c) {
            if (!Decimal::isValid((string) $c['amount']) || !Decimal::isPositive((string) $c['amount'])) {
                throw ValidationException::withMessages(['amount' => 'Every journal component needs a positive amount.']);
            }
            $sum = Decimal::fmt(Decimal::add($sum, (string) $c['amount']));
        }
        if (!Decimal::eq($sum, $amount)) {
            throw ValidationException::withMessages(['amount' => "Journal components ({$sum}) do not add up to the journal amount ({$amount})."]);
        }

        return DB::transaction(function () use ($spec, $tenant, $amount, $currency, $components) {
            $existing = DB::table('acc_journal_entries')->where('tenant_id', $tenant)
                ->where('source_module', $spec['source_module'])->where('source_type', $spec['source_type'])
                ->where('source_id', $spec['source_id'])->whereNull('reversed_by_id')
                ->lockForUpdate()->orderByDesc('id')->first();
            if ($existing) {
                return (int) $existing->id; // Retry-safe: one live journal per source record.
            }
            $resolved = [];
            $sums = [];
            foreach ($components as $c) {
                $mapping = $this->mapping($tenant, $c['event'], $spec['product_type'] ?? null, $spec['product_id'] ?? null);
                [$debit, $credit] = $this->accounts($tenant, $mapping, $spec['overrides'] ?? [], $currency);
                $config = $this->config($mapping);
                $value = Decimal::fmt($c['amount']);
                $resolved[] = ['event' => $c['event'], 'mapping_id' => (int) $mapping->id, 'amount' => $value,
                    'debit_account_id' => $debit, 'credit_account_id' => $credit,
                    'debit_source' => $config['debit'] ?? 'mapped', 'credit_source' => $config['credit'] ?? 'mapped'];
                foreach (['debit' => $debit, 'credit' => $credit] as $side => $account) {
                    $key = $side . ':' . $account;
                    $sums[$key] = Decimal::fmt(Decimal::add($sums[$key] ?? '0', $value));
                }
            }
            $lineSet = [];
            foreach ($sums as $key => $value) {
                [$side, $account] = explode(':', $key);
                $lineSet[] = ['side' => $side, 'account_id' => (int) $account, 'amount' => $value];
            }
            $number = app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $tenant, 'journal_entry', \Illuminate\Support\Carbon::parse($spec['posting_date']));
            $id = DB::table('acc_journal_entries')->insertGetId([
                'tenant_id' => $tenant, 'branch_id' => (int) $spec['branch_id'], 'journal_number' => $number,
                'posting_date' => $spec['posting_date'], 'document_date' => $spec['posting_date'],
                'description' => mb_substr($spec['description'], 0, 5000),
                'source_module' => $spec['source_module'], 'source_type' => $spec['source_type'], 'source_id' => (int) $spec['source_id'],
                'gl_mapping_id' => $resolved[0]['mapping_id'], 'currency_code' => $currency, 'exchange_rate' => '1.00000000',
                'total_debit' => $amount, 'total_credit' => $amount, 'status' => 'draft',
                'domain_lines' => json_encode(['components' => $resolved, 'lines' => $lineSet], JSON_THROW_ON_ERROR),
                'created_by' => (int) auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $lines = array_map(fn (array $l) => ['account_id' => $l['account_id'], 'description' => $spec['description'],
                'debit' => $l['side'] === 'debit' ? $l['amount'] : '0.0000', 'credit' => $l['side'] === 'credit' ? $l['amount'] : '0.0000',
                'client_id' => $spec['client_id'] ?? null, 'loan_id' => $spec['loan_id'] ?? null], $lineSet);
            $this->journals->insertLines($id, $tenant, $lines, $currency, '1.00000000');
            $this->workflow->event($id, 'domain_draft_created', null, null,
                $spec['source_module'] . ':' . $spec['source_type'] . '#' . $spec['source_id'] . ' via mapping(s) '
                . implode(', ', array_map(fn ($r) => $r['mapping_id'] . ' (' . $r['event'] . ' ' . $r['amount'] . ')', $resolved)));
            return $id;
        }, 3);
    }

    /** @return array{components:list<array>,lines:list<array>}|null the stored composition of a domain journal */
    public static function composition(object $journal): ?array
    {
        $raw = $journal->domain_lines ?? null;
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        return is_array($data) && isset($data['components'], $data['lines']) ? $data : null;
    }

    /** Amount per component event of a stored composition (e.g. loan.repayment.interest => 12.0000). */
    public static function componentAmounts(object $journal): array
    {
        $out = [];
        foreach (self::composition($journal)['components'] ?? [] as $c) {
            $out[$c['event']] = Decimal::fmt(Decimal::add($out[$c['event']] ?? '0', $c['amount']));
        }
        return $out;
    }

    /** Total of the lines on accounts substituted from the record's channel (what the payment moved). */
    public static function channelAmount(object $journal): ?string
    {
        $data = self::composition($journal);
        if (!$data) {
            return null;
        }
        $total = null;
        foreach ($data['components'] as $c) {
            if (($c['debit_source'] ?? null) === 'channel' || ($c['credit_source'] ?? null) === 'channel') {
                $total = Decimal::fmt(Decimal::add($total ?? '0', $c['amount']));
            }
        }
        return $total;
    }

    /** Most specific active mapping for the event. */
    public function mapping(int $tenant, string $event, ?string $productType, ?int $productId): object
    {
        $base = fn () => DB::table('acc_gl_mappings')->where('tenant_id', $tenant)->where('source_event', $event)->where('active', 1);
        $levels = [];
        if ($productType !== null && $productId !== null) {
            $levels[] = $base()->where('product_type', $productType)->where('product_id', $productId);
        }
        if ($productType !== null) {
            $levels[] = $base()->where('product_type', $productType)->whereNull('product_id');
        }
        $levels[] = $base()->whereNull('product_type')->whereNull('product_id');
        foreach ($levels as $query) {
            $rows = $query->limit(2)->get();
            if ($rows->count() > 1) {
                throw ValidationException::withMessages(['mapping' => "Two active GL mappings match {$event}; deactivate one."]);
            }
            if ($rows->count() === 1) {
                return $rows->first();
            }
        }
        throw ValidationException::withMessages(['mapping' => "No active GL mapping is configured for {$event}. Configure it under Accounting > GL mappings."]);
    }

    /** @return array{int,int} debit and credit account ids after substitutions */
    private function accounts(int $tenant, object $mapping, array $overrides, string $currency): array
    {
        $config = $this->config($mapping);
        $sides = [];
        foreach (['debit', 'credit'] as $side) {
            $source = $config[$side] ?? 'mapped';
            if ($source === 'mapped') {
                $sides[$side] = (int) $mapping->{$side . '_account_id'};
                continue;
            }
            if (!isset($overrides[$source]) || (int) $overrides[$source] <= 0) {
                throw ValidationException::withMessages(['mapping' => "Mapping {$mapping->source_event} needs a {$source} account on the {$side} side; none is configured for this record."]);
            }
            $sides[$side] = (int) $overrides[$source];
        }
        if ($sides['debit'] === $sides['credit']) {
            throw ValidationException::withMessages(['mapping' => 'Debit and credit resolve to the same GL account.']);
        }
        foreach ($sides as $side => $accountId) {
            $account = DB::table('acc_chart_of_accounts')->where('tenant_id', $tenant)->where('id', $accountId)->first();
            if (!$account || $account->status !== 'active') {
                throw ValidationException::withMessages(['mapping' => "The {$side} GL account is missing or inactive."]);
            }
            if ($account->currency_code && strtoupper($account->currency_code) !== $currency) {
                throw ValidationException::withMessages(['mapping' => "The {$side} GL account currency differs from the transaction currency."]);
            }
        }
        return [$sides['debit'], $sides['credit']];
    }

    /** @return array<string,string> */
    public function config(object $mapping): array
    {
        $raw = $mapping->configuration ?? null;
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
        $data = is_array($data) ? $data : [];
        $allowed = ['mapped', 'channel', 'expense_category'];
        return array_filter([
            'debit' => in_array($data['debit'] ?? 'mapped', $allowed, true) ? ($data['debit'] ?? 'mapped') : 'invalid',
            'credit' => in_array($data['credit'] ?? 'mapped', $allowed, true) ? ($data['credit'] ?? 'mapped') : 'invalid',
        ]);
    }

    /**
     * Posting-time control for a domain journal (called by JournalWorkflowService inside its lock). Every component
     * mapping must still be active for this tenant and every non-substituted side must still be the mapped account;
     * the journal's lines must equal the stored line set exactly. Journals drafted before Phase 6 (no stored
     * composition) keep the original rule: exactly one debit and one credit line on the recorded mapping.
     */
    public function assertPostable(object $journal, $lines, int $tenant): void
    {
        abort_unless($journal->gl_mapping_id, 422, 'A domain journal must reference the GL mapping it was built from.');
        $data = self::composition($journal);
        if ($data) {
            foreach ($data['components'] as $c) {
                $mapping = DB::table('acc_gl_mappings')->where('tenant_id', $tenant)->where('id', (int) $c['mapping_id'])->first();
                abort_unless($mapping && $mapping->active && $mapping->source_event === $c['event'], 422,
                    "The GL mapping for {$c['event']} is missing, inactive or changed.");
                $config = $this->config($mapping);
                abort_if(in_array('invalid', $config, true), 422, 'The GL mapping configuration is invalid.');
                foreach (['debit', 'credit'] as $side) {
                    abort_unless(($config[$side] ?? 'mapped') === ($c[$side . '_source'] ?? 'mapped'), 422,
                        "The {$side} side of mapping {$c['event']} changed since the journal was drafted.");
                    if (($config[$side] ?? 'mapped') === 'mapped') {
                        abort_unless((int) $c[$side . '_account_id'] === (int) $mapping->{$side . '_account_id'}, 422,
                            "The {$side} account of mapping {$c['event']} changed since the journal was drafted; redraft it.");
                    }
                }
            }
            $actual = [];
            foreach ($lines as $l) {
                foreach (['debit', 'credit'] as $side) {
                    if (Decimal::isPositive((string) $l->{$side})) {
                        $key = $side . ':' . (int) $l->account_id;
                        $actual[$key] = Decimal::fmt(Decimal::add($actual[$key] ?? '0', (string) $l->{$side}));
                    }
                }
            }
            $expected = [];
            foreach ($data['lines'] as $l) {
                $expected[$l['side'] . ':' . (int) $l['account_id']] = Decimal::fmt($l['amount']);
            }
            ksort($actual);
            ksort($expected);
            abort_unless($actual === $expected, 422, 'The journal lines differ from the lines built from the GL mappings.');
            return;
        }
        $mapping = DB::table('acc_gl_mappings')->where('tenant_id', $tenant)->where('id', $journal->gl_mapping_id)->first();
        abort_unless($mapping && $mapping->active, 422, 'The GL mapping for this domain journal is missing or inactive.');
        abort_unless($lines->count() === 2, 422, 'A domain journal has exactly one debit and one credit line.');
        $config = $this->config($mapping);
        abort_if(in_array('invalid', $config, true), 422, 'The GL mapping configuration is invalid.');
        $debit = $lines->first(fn ($l) => Decimal::isPositive((string) $l->debit));
        $credit = $lines->first(fn ($l) => Decimal::isPositive((string) $l->credit));
        abort_unless($debit && $credit, 422, 'A domain journal has exactly one debit and one credit line.');
        foreach (['debit' => $debit, 'credit' => $credit] as $side => $line) {
            if (($config[$side] ?? 'mapped') === 'mapped') {
                abort_unless((int) $line->account_id === (int) $mapping->{$side . '_account_id'}, 422,
                    "The {$side} line does not use the mapped GL account.");
            }
        }
    }
}
