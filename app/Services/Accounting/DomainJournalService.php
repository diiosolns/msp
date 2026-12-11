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
    public const MODULES = ['settlement', 'bank_reconciliation', 'payment_reconciliation'];

    public function __construct(
        private readonly BankingAccess $access,
        private readonly JournalService $journals,
        private readonly JournalWorkflowAccess $workflow,
    ) {}

    /**
     * @param array{source_module:string, source_type:string, source_id:int, event:string, branch_id:int,
     *   amount:string, currency:string, posting_date:string, description:string, product_type?:?string,
     *   product_id?:?int, overrides?:array<string,int>, client_id?:?int, loan_id?:?int, prefix?:string} $spec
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

        return DB::transaction(function () use ($spec, $tenant, $amount, $currency) {
            $existing = DB::table('acc_journal_entries')->where('tenant_id', $tenant)
                ->where('source_module', $spec['source_module'])->where('source_type', $spec['source_type'])
                ->where('source_id', $spec['source_id'])->whereNull('reversed_by_id')
                ->lockForUpdate()->orderByDesc('id')->first();
            if ($existing) {
                return (int) $existing->id; // Retry-safe: one live journal per source record.
            }
            $mapping = $this->mapping($tenant, $spec['event'], $spec['product_type'] ?? null, $spec['product_id'] ?? null);
            [$debit, $credit] = $this->accounts($tenant, $mapping, $spec['overrides'] ?? [], $currency);
            $number = ($spec['prefix'] ?? 'DOM') . '-' . $spec['source_id'] . '-' . strtoupper(Str::random(6));
            $id = DB::table('acc_journal_entries')->insertGetId([
                'tenant_id' => $tenant, 'branch_id' => (int) $spec['branch_id'], 'journal_number' => $number,
                'posting_date' => $spec['posting_date'], 'document_date' => $spec['posting_date'],
                'description' => mb_substr($spec['description'], 0, 5000),
                'source_module' => $spec['source_module'], 'source_type' => $spec['source_type'], 'source_id' => (int) $spec['source_id'],
                'gl_mapping_id' => (int) $mapping->id, 'currency_code' => $currency, 'exchange_rate' => '1.00000000',
                'total_debit' => $amount, 'total_credit' => $amount, 'status' => 'draft',
                'created_by' => (int) auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $lines = [
                ['account_id' => $debit, 'description' => $spec['description'], 'debit' => $amount, 'credit' => '0.0000'],
                ['account_id' => $credit, 'description' => $spec['description'], 'debit' => '0.0000', 'credit' => $amount],
            ];
            foreach ($lines as &$line) {
                $line['client_id'] = $spec['client_id'] ?? null;
                $line['loan_id'] = $spec['loan_id'] ?? null;
            }
            unset($line);
            $this->journals->insertLines($id, $tenant, $lines, $currency, '1.00000000');
            $this->workflow->event($id, 'domain_draft_created', null, null,
                $spec['source_module'] . ':' . $spec['source_type'] . '#' . $spec['source_id'] . ' via mapping ' . $mapping->id . ' (' . $spec['event'] . ')');
            return $id;
        }, 3);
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
     * Posting-time control for a domain journal (called by JournalWorkflowService inside its lock):
     * an active tenant mapping for the recorded mapping id, exactly two lines (one debit, one credit), and every
     * non-substituted side on the mapped account.
     */
    public function assertPostable(object $journal, $lines, int $tenant): void
    {
        abort_unless($journal->gl_mapping_id, 422, 'A domain journal must reference the GL mapping it was built from.');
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
