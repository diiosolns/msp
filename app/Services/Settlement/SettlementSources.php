<?php

namespace App\Services\Settlement;

use App\Models\Loans\LoanDisbursement;
use App\Support\Money\Decimal;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reads the facts a settlement must match from the business record itself (never from the browser) and
 * hands a confirmed, journal-posted settlement back to the record's own trusted entry point.
 */
final class SettlementSources
{
    public function __construct(private readonly TenantAccess $access) {}

    public static function types(): array
    {
        return array_keys(config('settlement.sources', []));
    }

    /**
     * Records of each type that are waiting for a settlement in the given branches, for the "Open settlement" picker:
     * [type => [id => label]]. The service still re-checks every fact when the settlement is opened.
     *
     * @param  list<int>  $branches
     * @return array<string, array<string, string>>
     */
    public function candidates(array $branches, int $limit = 300): array
    {
        $tenant = $this->access->id();
        $settled = fn (string $type) => DB::table('pay_transactions')->where('tenant_id', $tenant)->where('source_type', $type)->whereNotNull('source_id')->pluck('source_id')->all();
        $money = fn ($amount, $currency) => number_format((float) $amount, 2).' '.strtoupper((string) $currency);
        $out = [];
        foreach (self::types() as $type) {
            $rows = collect();
            switch ($type) {
                case 'loan_disbursement':
                    $rows = DB::table('loan_disbursements as d')->join('loan_accounts as l', 'l.id', '=', 'd.loan_id')
                        ->where('d.tenant_id', $tenant)->where('d.status', 'approved')->whereNotNull('d.approved_by')
                        ->where('l.status', 'pending_disbursement')->whereIn('d.branch_id', $branches)->whereNotIn('d.id', $settled($type))
                        ->orderByDesc('d.id')->limit($limit)->get(['d.id', 'd.disbursement_number as ref', 'l.loan_number as extra', 'd.net_amount', 'd.amount', 'd.currency_code'])
                        ->map(fn ($r) => [$r->id, $r->ref.' · loan '.$r->extra.' · '.$money($r->net_amount ?? $r->amount, $r->currency_code)]);
                    break;
                case 'loan_repayment':
                    $rows = DB::table('loan_repayments as r')->leftJoin('loan_accounts as l', 'l.id', '=', 'r.loan_id')
                        ->where('r.tenant_id', $tenant)->where('r.status', 'pending')->whereIn('r.branch_id', $branches)->whereNotIn('r.id', $settled($type))
                        ->orderByDesc('r.id')->limit($limit)->get(['r.id', 'r.receipt_number as ref', 'l.loan_number as extra', 'r.amount', 'r.currency_code'])
                        ->map(fn ($r) => [$r->id, $r->ref.' · loan '.$r->extra.' · '.$money($r->amount, $r->currency_code)]);
                    break;
                case 'loan_recovery':
                    $rows = DB::table('loan_recoveries as r')->leftJoin('loan_accounts as l', 'l.id', '=', 'r.loan_id')
                        ->where('r.tenant_id', $tenant)->where('r.status', 'pending')
                        ->where(fn ($q) => $q->whereIn('r.branch_id', $branches)->orWhere(fn ($x) => $x->whereNull('r.branch_id')->whereIn('l.branch_id', $branches)))
                        ->whereNotIn('r.id', $settled($type))
                        ->orderByDesc('r.id')->limit($limit)->get(['r.id', 'l.loan_number as extra', 'r.amount', DB::raw('COALESCE(r.currency_code, l.currency_code) as currency_code')])
                        ->map(fn ($r) => [$r->id, 'Recovery #'.$r->id.' · loan '.$r->extra.' · '.$money($r->amount, $r->currency_code)]);
                    break;
                case 'savings_deposit':
                case 'savings_withdrawal':
                    $rows = DB::table('savings_transactions as t')->leftJoin('savings_accounts as a', 'a.id', '=', 't.savings_account_id')
                        ->where('t.tenant_id', $tenant)->where('t.transaction_type', substr($type, 8))->where('t.status', 'approved')
                        ->whereIn('t.branch_id', $branches)->whereNotIn('t.id', $settled($type))
                        ->orderByDesc('t.id')->limit($limit)->get(['t.id', 't.transaction_number as ref', 'a.account_number as extra', 't.amount', 'a.currency_code'])
                        ->map(fn ($r) => [$r->id, $r->ref.' · account '.$r->extra.' · '.$money($r->amount, $r->currency_code)]);
                    break;
                case 'payment_refund':
                    $rows = DB::table('pay_refunds as r')->join('pay_transactions as p', 'p.id', '=', 'r.payment_transaction_id')
                        ->where('r.tenant_id', $tenant)->where('r.status', 'approved')->whereNotNull('r.approved_by')
                        ->whereIn('p.branch_id', $branches)->whereNotIn('r.id', $settled($type))
                        ->orderByDesc('r.id')->limit($limit)->get(['r.id', 'r.refund_reference as ref', 'p.transaction_number as extra', 'r.amount', 'p.currency_code'])
                        ->map(fn ($r) => [$r->id, $r->ref.' · of '.$r->extra.' · '.$money($r->amount, $r->currency_code)]);
                    break;
                case 'expense_payment':
                    $rows = DB::table('acc_expenses')->where('tenant_id', $tenant)->where('status', 'approved')->whereNotNull('approved_by')
                        ->whereIn('branch_id', $branches)->whereNotIn('id', $settled($type))
                        ->orderByDesc('id')->limit($limit)->get(['id', 'expense_number', 'description', 'amount', 'tax_amount', 'currency_code'])
                        ->map(fn ($r) => [$r->id, ($r->expense_number ?: 'Expense #'.$r->id).' · '.mb_substr((string) $r->description, 0, 60).' · '.$money((float) $r->amount + (float) ($r->tax_amount ?? 0), $r->currency_code)]);
                    break;
            }
            $out[$type] = $rows->mapWithKeys(fn ($r) => [(string) $r[0] => $r[1]])->all();
        }
        return $out;
    }

    /**
     * @return array{type:string,id:int,branch_id:int,amount:string,currency:string,direction:string,purpose:string,
     *   client_id:?int,initiated_by:?int,product_type:?string,product_id:?int,loan_id:?int,overrides:array<string,int>,
     *   description:string,module:string,event:string,status:string,settleable:bool}
     */
    public function facts(string $type, int $id, bool $lock = false): array
    {
        $def = config('settlement.sources.' . $type);
        abort_unless(is_array($def), 422, 'This record type cannot be settled.');
        $tenant = $this->access->id();
        $q = fn (string $table) => $lock ? DB::table($table)->where('tenant_id', $tenant)->lockForUpdate() : DB::table($table)->where('tenant_id', $tenant);
        $base = ['type' => $type, 'id' => $id, 'direction' => $def['direction'], 'purpose' => $type, 'module' => $def['module'],
            'event' => $def['event'], 'product_type' => null, 'product_id' => null, 'loan_id' => null, 'overrides' => [], 'client_id' => null];

        switch ($type) {
            case 'loan_disbursement':
                $r = $q('loan_disbursements')->where('id', $id)->first();
                abort_unless($r, 404);
                $loan = DB::table('loan_accounts')->where('tenant_id', $tenant)->where('id', $r->loan_id)->first();
                // The payment moves the net payout (principal less withheld upfront fees); the journal carries the principal.
                return ['client_id' => $loan ? (int) $loan->client_id : null, 'product_type' => 'loan',
                    'product_id' => $loan ? (int) $loan->loan_product_id : null, 'loan_id' => (int) $r->loan_id] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => Decimal::fmt($r->net_amount ?? $r->amount),
                    'journal_amount' => Decimal::fmt($r->amount), 'currency' => strtoupper($r->currency_code),
                    'initiated_by' => $r->initiated_by ? (int) $r->initiated_by : null,
                    'description' => 'Loan disbursement ' . $r->disbursement_number, 'status' => (string) $r->status,
                    'settleable' => $r->status === 'approved' && $r->approved_by && $loan && $loan->status === 'pending_disbursement'];
            case 'loan_repayment':
                $r = $q('loan_repayments')->where('id', $id)->first();
                abort_unless($r, 404);
                $loan = DB::table('loan_accounts')->where('tenant_id', $tenant)->where('id', $r->loan_id)->first();
                return ['client_id' => $loan ? (int) $loan->client_id : null, 'product_type' => 'loan',
                    'product_id' => $loan ? (int) $loan->loan_product_id : null, 'loan_id' => (int) $r->loan_id] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => Decimal::fmt($r->amount),
                    'currency' => strtoupper($r->currency_code), 'initiated_by' => $r->received_by ? (int) $r->received_by : null,
                    'description' => 'Loan repayment ' . $r->receipt_number, 'status' => (string) $r->status, 'settleable' => $r->status === 'pending'];
            case 'loan_recovery':
                $r = $q('loan_recoveries')->where('id', $id)->first();
                abort_unless($r, 404);
                $loan = DB::table('loan_accounts')->where('tenant_id', $tenant)->where('id', $r->loan_id)->first();
                $writeOff = DB::table('loan_write_offs')->where('tenant_id', $tenant)->where('id', $r->write_off_id)->first();
                return ['client_id' => $loan ? (int) $loan->client_id : null, 'product_type' => 'loan',
                    'product_id' => $loan ? (int) $loan->loan_product_id : null, 'loan_id' => (int) $r->loan_id] + $base + [
                    'branch_id' => (int) ($r->branch_id ?? $loan?->branch_id), 'amount' => Decimal::fmt($r->amount),
                    'currency' => strtoupper((string) ($r->currency_code ?? $loan?->currency_code)),
                    'initiated_by' => $r->requested_by ? (int) $r->requested_by : null,
                    'description' => 'Recovery on written-off loan ' . ($loan->loan_number ?? '#' . $r->loan_id), 'status' => (string) ($r->status ?? 'legacy'),
                    'settleable' => $r->status === 'pending' && $writeOff && $writeOff->status === 'posted'];
            case 'savings_deposit':
            case 'savings_withdrawal':
                $r = $q('savings_transactions')->where('id', $id)->first();
                abort_unless($r, 404);
                abort_unless('savings_' . $r->transaction_type === $type, 422, 'Savings transaction type does not match.');
                $account = DB::table('savings_accounts')->where('tenant_id', $tenant)->where('id', $r->savings_account_id)->first();
                // A withdrawal's product fee is charged in the same journal: the payment moves the amount, the journal
                // carries amount + fee (savings.withdrawal + savings.withdrawal.fee).
                $fee = $type === 'savings_withdrawal' ? Decimal::fmt($r->fee_amount ?? '0') : '0.0000';
                return ['client_id' => $account ? (int) $account->client_id : null, 'product_type' => 'savings',
                    'product_id' => $account ? (int) $account->savings_product_id : null] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => Decimal::fmt($r->amount),
                    'journal_amount' => Decimal::fmt(Decimal::add($r->amount, $fee)), 'fee_amount' => $fee,
                    'currency' => strtoupper((string) ($account->currency_code ?? '')), 'initiated_by' => $r->initiated_by ? (int) $r->initiated_by : null,
                    'description' => 'Savings ' . $r->transaction_type . ' ' . $r->transaction_number, 'status' => (string) $r->status,
                    'settleable' => $r->status === 'approved' && $account && in_array($account->status, ['active', 'approved'], true)];
            case 'payment_refund':
                $r = $q('pay_refunds')->where('id', $id)->first();
                abort_unless($r, 404);
                $original = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', $r->payment_transaction_id)->first();
                abort_unless($original, 404);
                return ['client_id' => $original->client_id ? (int) $original->client_id : null] + $base + ['branch_id' => (int) $original->branch_id,
                    'amount' => Decimal::fmt($r->amount), 'currency' => strtoupper($original->currency_code),
                    'initiated_by' => $r->requested_by ? (int) $r->requested_by : null,
                    'description' => 'Refund ' . $r->refund_reference . ' of ' . $original->transaction_number, 'status' => (string) $r->status,
                    'settleable' => $r->status === 'approved' && $r->approved_by];
            case 'expense_payment':
                $r = $q('acc_expenses')->where('id', $id)->first();
                abort_unless($r, 404);
                $category = DB::table('acc_expense_categories')->where('tenant_id', $tenant)->where('id', $r->category_id)->first();
                $amount = Decimal::fmt(Decimal::add($r->amount, $r->tax_amount ?? '0'));
                return ['overrides' => $category && $category->gl_account_id ? ['expense_category' => (int) $category->gl_account_id] : []] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => $amount, 'currency' => strtoupper($r->currency_code),
                    'initiated_by' => $r->requested_by ? (int) $r->requested_by : null,
                    'description' => 'Expense ' . ($r->expense_number ?: '#' . $r->id) . ': ' . mb_substr((string) $r->description, 0, 200),
                    'status' => (string) $r->status, 'settleable' => $r->status === 'approved' && $r->approved_by];
        }
        abort(422, 'This record type cannot be settled.');
    }

    /**
     * The journal components for a settlement: one GL mapping event per economic component.
     *  - loan_disbursement: loan.disbursement (Dr portfolio / Cr channel) for the payout, plus loan.disbursement.fees
     *    (Dr portfolio / Cr fee income) for upfront fees withheld from it;
     *  - loan_repayment: the allocation the repayment will receive, by component: loan.repayment (principal,
     *    Dr channel / Cr portfolio), loan.repayment.interest, loan.repayment.fees and loan.repayment.penalty
     *    (Dr channel / Cr income). Interest, fees and penalties are recognised when received (decision D-24).
     *    LoanRepaymentService::postConfirmed re-allocates under the loan lock and refuses a difference.
     *  - anything else: the source's single event.
     *
     * @return list<array{event:string,amount:string}>
     */
    public function journalComponents(array $facts): array
    {
        $tenant = $this->access->id();
        if ($facts['type'] === 'loan_disbursement') {
            $fee = (string) (DB::table('loan_disbursements')->where('tenant_id', $tenant)->where('id', $facts['id'])->value('fee_amount') ?? '0');
            return Decimal::isPositive($fee)
                ? [['event' => 'loan.disbursement', 'amount' => $facts['amount']], ['event' => 'loan.disbursement.fees', 'amount' => Decimal::fmt($fee)]]
                : [['event' => 'loan.disbursement', 'amount' => $facts['amount']]];
        }
        if ($facts['type'] === 'loan_repayment') {
            $loan = \App\Models\Loans\LoanAccount::query()->where('tenant_id', $tenant)->whereKey($facts['loan_id'])->lockForUpdate()->firstOrFail();
            if (!in_array($loan->status, ['active', 'overdue', 'in_arrears'], true)) {
                throw ValidationException::withMessages(['loan' => 'The loan is ' . $loan->status . '; this receipt cannot be applied. Refund it or apply it elsewhere.']);
            }
            // One repayment journal in flight per loan: a second preview would allocate the same unpaid components.
            $inFlight = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('source_type', 'loan_repayment')
                ->where('source_id', '<>', $facts['id'])->whereIn('settlement_status', ['journal_pending', 'journal_posted'])
                ->whereIn('source_id', DB::table('loan_repayments')->where('tenant_id', $tenant)->where('loan_id', $loan->id)->select('id'))->exists();
            if ($inFlight) {
                throw ValidationException::withMessages(['loan' => 'Another repayment of this loan is being journalised; complete it first.']);
            }
            $result = app(\App\Services\Loans\RepaymentAllocator::class)->allocate($loan, $facts['amount']);
            if (\App\Services\Loans\RepaymentAllocator::units($result['unallocated']) > 0) {
                throw ValidationException::withMessages(['amount' => 'The receipt exceeds the unpaid scheduled amounts by ' . $result['unallocated'] . '; overpayment is not accepted. Refund the difference.']);
            }
            return self::repaymentComponents($result['allocations']);
        }
        if ($facts['type'] === 'savings_withdrawal' && Decimal::isPositive($facts['fee_amount'] ?? '0')) {
            return [['event' => 'savings.withdrawal', 'amount' => $facts['amount']], ['event' => 'savings.withdrawal.fee', 'amount' => $facts['fee_amount']]];
        }
        return [['event' => $facts['event'], 'amount' => $facts['amount']]];
    }

    /** @return list<array{event:string,amount:string}> */
    public static function repaymentComponents(array $allocations): array
    {
        $events = ['principal' => 'loan.repayment', 'interest' => 'loan.repayment.interest', 'fees' => 'loan.repayment.fees', 'penalty' => 'loan.repayment.penalty'];
        $units = array_fill_keys(array_keys($events), 0);
        foreach ($allocations as $a) {
            $units[$a['component']] += \App\Services\Loans\RepaymentAllocator::units($a['amount']);
        }
        $out = [];
        foreach ($events as $component => $event) {
            if ($units[$component] > 0) {
                $out[] = ['event' => $event, 'amount' => \App\Services\Loans\RepaymentAllocator::decimal($units[$component])];
            }
        }
        return $out;
    }

    /** Hands the settlement back to the record's trusted entry point. Each target re-verifies the evidence itself. */
    public function finalize(string $type, int $id, int $paymentId, int $journalId, string $externalReference): void
    {
        $tenant = $this->access->id();
        switch ($type) {
            case 'loan_disbursement':
                $record = LoanDisbursement::query()->where('tenant_id', $tenant)->findOrFail($id);
                app(\App\Services\Loans\LoanDisbursementService::class)->finalizeConfirmedSettlement($record, $paymentId, $journalId, $externalReference);
                return;
            case 'loan_repayment':
                app(\App\Services\Loans\LoanRepaymentService::class)->postConfirmed($id, $paymentId, $journalId);
                return;
            case 'loan_recovery':
                app(\App\Services\Loans\LoanRecoveryService::class)->postConfirmed($id, $paymentId, $journalId);
                return;
            case 'savings_deposit':
            case 'savings_withdrawal':
                app(\App\Services\Savings\SavingsTransactionService::class)->postConfirmed($id, $paymentId, $journalId);
                return;
            case 'payment_refund':
            case 'expense_payment':
                $this->finalizeInternal($type, $id, $paymentId, $journalId);
                return;
        }
        abort(422, 'This record type cannot be settled.');
    }

    private function finalizeInternal(string $type, int $id, int $paymentId, int $journalId): void
    {
        $tenant = $this->access->id();
        $table = $type === 'payment_refund' ? 'pay_refunds' : 'acc_expenses';
        DB::transaction(function () use ($type, $id, $paymentId, $journalId, $tenant, $table) {
            $record = DB::table($table)->where('tenant_id', $tenant)->where('id', $id)->lockForUpdate()->first();
            abort_unless($record, 404);
            $done = $type === 'payment_refund' ? 'completed' : 'paid';
            $link = $type === 'payment_refund' ? 'payment_transaction_out_id' : 'payment_transaction_id';
            if ($record->status === $done) {
                abort_unless((int) $record->{$link} === $paymentId, 409, 'This record was settled with other evidence.');
                return;
            }
            $facts = $this->facts($type, $id);
            $this->access->manage('payments.settlements.create', $facts['branch_id']);
            if (!$facts['settleable']) {
                throw ValidationException::withMessages(['status' => 'The record is no longer awaiting settlement.']);
            }
            $this->assertEvidence($facts, $paymentId, $journalId);
            $update = ['status' => $done, $link => $paymentId, 'updated_at' => now()];
            if ($type === 'payment_refund') {
                $update['processed_at'] = now();
                $update['provider_reference'] = DB::table('pay_transactions')->where('id', $paymentId)->value('provider_reference');
            } else {
                $update['paid_at'] = now();
                $update['journal_entry_id'] = $journalId;
            }
            DB::table($table)->where('tenant_id', $tenant)->where('id', $id)->update($update);
            $this->access->record($type . '.settled', $table, $id, ['status' => $record->status], ['status' => $done, 'payment_transaction_id' => $paymentId, 'journal_entry_id' => $journalId]);
        }, 3);
    }

    /**
     * Shared evidence rule: completed payment and posted, unreversed, balanced journal of the exact amount and
     * currency, both referencing this record, in the record's branch, and not consumed by any other settlement.
     */
    public function assertEvidence(array $facts, int $paymentId, int $journalId): void
    {
        $tenant = $this->access->id();
        $payment = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', $paymentId)->lockForUpdate()->first();
        $journal = DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('id', $journalId)->lockForUpdate()->first();
        $ok = $payment && $payment->status === 'completed' && $payment->completed_at
            && (int) $payment->branch_id === $facts['branch_id'] && $payment->direction === $facts['direction']
            && strtoupper($payment->currency_code) === $facts['currency'] && Decimal::eq($payment->amount, $facts['amount'])
            && $payment->source_type === $facts['type'] && (int) $payment->source_id === $facts['id'];
        if (!$ok) {
            throw ValidationException::withMessages(['payment' => 'A completed payment for exactly this record, amount, currency and direction is required.']);
        }
        $ok = $journal && $journal->status === 'posted' && $journal->posted_at && $journal->reversed_by_id === null
            && (int) $journal->branch_id === $facts['branch_id'] && strtoupper($journal->currency_code) === $facts['currency']
            && Decimal::eq($journal->total_debit, $journal->total_credit) && Decimal::eq($journal->total_debit, $facts['journal_amount'] ?? $facts['amount'])
            && (\App\Services\Accounting\DomainJournalService::channelAmount($journal) === null
                || Decimal::eq(\App\Services\Accounting\DomainJournalService::channelAmount($journal), $facts['amount']))
            && $journal->source_type === $facts['type'] && (int) $journal->source_id === $facts['id'];
        if (!$ok) {
            throw ValidationException::withMessages(['journal' => 'A posted, balanced journal for exactly this record and amount is required.']);
        }
        $reused = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', '<>', $paymentId)
            ->where('journal_entry_id', $journalId)->exists();
        if ($reused) {
            throw ValidationException::withMessages(['journal' => 'This journal already settles another payment.']);
        }
    }
}
