<?php

namespace App\Services\Settlement;

use App\Models\Payments\PayTransaction;
use App\Models\Tenancy\TenantIntegration;
use App\Services\Accounting\DomainJournalService;
use App\Support\Money\Decimal;
use App\Support\TenantAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Trusted handoff between an external settlement and the local business record.
 *
 * settlement_status (pay_transactions), each step retry-safe and visible on Payments > Settlements:
 *   awaiting_evidence  instruction opened from the business record (amount, currency, direction, branch, client
 *                      and purpose are read from the record, never from the form)
 *   evidence_recorded  cash/bank: a maker recorded the receipt or bank advice reference
 *   settled            evidence confirmed (independent checker, or provider adapter for provider channels);
 *                      the payment is `completed`
 *   journal_pending    a domain journal draft was built from the GL mapping; it follows the journal workflow
 *   journal_posted     the checker posted the journal; the business record is being completed
 *   completed          the business record accepted the payment and journal (loan/savings/refund/expense)
 *   failed             verified provider failure; the settlement key is released so a new attempt can be opened
 *   exception          conflicting evidence or a completion the record refused; needs reconciliation
 */
final class SettlementService
{
    public const OPEN = ['awaiting_evidence', 'evidence_recorded'];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly SettlementSources $sources,
        private readonly DomainJournalService $domainJournals,
    ) {}

    public function channel(string $methodType): array
    {
        $policy = config('settlement.channels.' . $methodType);
        abort_unless(is_array($policy), 422, 'No settlement policy is defined for the ' . $methodType . ' channel.');
        return $policy;
    }

    public function find(int $id): PayTransaction
    {
        $this->access->manage('payments.settlements.view');
        return PayTransaction::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->access->branchIdsFor('payments.settlements.view'))
            ->whereNotNull('settlement_status')->findOrFail($id);
    }

    /** Opens (or returns the open) settlement instruction for a business record. */
    public function open(string $type, int $sourceId, array $data): PayTransaction
    {
        $this->tables();
        $facts = $this->sources->facts($type, $sourceId);
        $this->access->manage('payments.settlements.create', $facts['branch_id']);
        $tenant = $this->access->id();
        return DB::transaction(function () use ($type, $sourceId, $data, $tenant) {
            $facts = $this->sources->facts($type, $sourceId, true);
            $key = $type . ':' . $sourceId;
            $existing = PayTransaction::query()->where('tenant_id', $tenant)->where('settlement_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->method_id !== (int) $data['method_id']) {
                    throw ValidationException::withMessages(['method_id' => 'A settlement is already open for this record through another channel.']);
                }
                return $existing; // Retry of the same request.
            }
            if (!$facts['settleable']) {
                throw ValidationException::withMessages(['source' => 'This record is not awaiting settlement (status ' . $facts['status'] . ').']);
            }
            if (!Decimal::isPositive($facts['amount']) || strlen($facts['currency']) !== 3) {
                throw ValidationException::withMessages(['source' => 'The record has no positive amount and currency to settle.']);
            }
            $method = DB::table('pay_methods')->where('tenant_id', $tenant)->where('id', (int) $data['method_id'])->where('enabled', 1)->first();
            if (!$method) {
                throw ValidationException::withMessages(['method_id' => 'Select an enabled payment method of this institution.']);
            }
            $policy = $this->channel($method->method_type);
            $link = $this->channelAccount($policy, $data, $facts, $tenant);
            $uuid = (string) Str::uuid();
            $payment = PayTransaction::query()->create([
                'tenant_id' => $tenant, 'branch_id' => $facts['branch_id'], 'uuid' => $uuid, 'transaction_number' => 'PENDING-' . $uuid,
                'method_id' => (int) $method->id, 'provider' => $link['provider'], 'provider_reference' => null,
                'direction' => $facts['direction'], 'purpose' => $facts['purpose'], 'source_type' => $type, 'source_id' => $sourceId,
                'client_id' => $facts['client_id'], 'amount' => $facts['amount'], 'currency_code' => $facts['currency'],
                'fee_amount' => '0.0000', 'status' => 'pending', 'idempotency_key' => null, 'initiated_at' => now(),
                'completed_at' => null, 'raw_metadata' => null,
            ]);
            DB::table('pay_transactions')->where('id', $payment->id)->update([
                'transaction_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $tenant, 'payment'),
                'settlement_key' => $key, 'settlement_status' => 'awaiting_evidence',
                'integration_id' => $link['integration_id'], 'cashbox_id' => $link['cashbox_id'], 'bank_account_id' => $link['bank_account_id'],
            ]);
            $this->access->record('settlement.opened', 'pay_transactions', $payment->id, null,
                ['source' => $key, 'amount' => $facts['amount'], 'currency' => $facts['currency'], 'direction' => $facts['direction'], 'channel' => $method->method_type]);
            return $payment->fresh();
        }, 3);
    }

    /** @return array{provider:?string,integration_id:?int,cashbox_id:?int,bank_account_id:?int} */
    private function channelAccount(array $policy, array $data, array $facts, int $tenant): array
    {
        $link = ['provider' => null, 'integration_id' => null, 'cashbox_id' => null, 'bank_account_id' => null];
        switch ($policy['account']) {
            case 'cashbox':
                $box = DB::table('acc_cashboxes')->where('tenant_id', $tenant)->where('id', (int) ($data['cashbox_id'] ?? 0))
                    ->where('branch_id', $facts['branch_id'])->where('status', 'active')->first();
                if (!$box || !$box->gl_account_id) {
                    throw ValidationException::withMessages(['cashbox_id' => 'Select an active cashbox with a GL account in the record\'s branch.']);
                }
                $link['cashbox_id'] = (int) $box->id;
                break;
            case 'bank_account':
                $bank = DB::table('acc_bank_accounts')->where('tenant_id', $tenant)->where('id', (int) ($data['bank_account_id'] ?? 0))
                    ->where('branch_id', $facts['branch_id'])->where('status', 'active')->first();
                if (!$bank || !$bank->gl_account_id || strtoupper($bank->currency_code) !== $facts['currency']) {
                    throw ValidationException::withMessages(['bank_account_id' => 'Select an active bank account in the record\'s branch and currency.']);
                }
                $link['bank_account_id'] = (int) $bank->id;
                break;
            case 'integration':
                $integration = DB::table('tenant_integrations')->where('tenant_id', $tenant)->where('id', (int) ($data['integration_id'] ?? 0))
                    ->where('status', 'active')->first();
                if (!$integration) {
                    throw ValidationException::withMessages(['integration_id' => 'Select an active payment provider integration.']);
                }
                $link['integration_id'] = (int) $integration->id;
                $link['provider'] = (string) $integration->provider;
                break;
            default:
                abort(422, 'Unsupported channel account.');
        }
        return $link;
    }

    /** Maker step for cash and bank channels: the receipt number or bank advice reference. */
    public function recordEvidence(int $id, array $data): PayTransaction
    {
        $this->tables();
        $tenant = $this->access->id();
        return DB::transaction(function () use ($id, $data, $tenant) {
            $p = $this->lock($tenant, $id);
            $this->access->manage('payments.settlements.create', (int) $p->branch_id);
            $policy = $this->policyFor($p);
            abort_unless($policy['checker'] === 'independent_user', 422, 'Provider channels are settled only by verified provider evidence.');
            $reference = trim((string) $data['reference']);
            if ($p->settlement_status === 'evidence_recorded' && $p->evidence_reference === $reference) {
                return $p; // Retry.
            }
            abort_unless($p->settlement_status === 'awaiting_evidence', 422, 'Evidence can only be recorded while the settlement awaits evidence.');
            $type = $policy['evidence'][0];
            $used = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('evidence_type', $type)
                ->where('evidence_reference', $reference)->where('id', '<>', $p->id)->exists();
            if ($used) {
                throw ValidationException::withMessages(['reference' => 'This evidence reference is already used by another settlement.']);
            }
            try {
                DB::table('pay_transactions')->where('id', $p->id)->update([
                    'settlement_status' => 'evidence_recorded', 'evidence_type' => $type, 'evidence_reference' => $reference,
                    'evidence_recorded_by' => (int) auth()->id(), 'status' => 'processing', 'updated_at' => now(),
                ]);
            } catch (QueryException $e) {
                throw ValidationException::withMessages(['reference' => 'This evidence reference is already used by another settlement.']);
            }
            $this->access->record('settlement.evidence_recorded', 'pay_transactions', $p->id, ['settlement_status' => 'awaiting_evidence'],
                ['evidence_type' => $type, 'evidence_reference' => $reference]);
            return $p->fresh();
        }, 3);
    }

    /**
     * Checker step for cash and bank channels. The checker re-keys the reference and amount from the physical
     * receipt or bank advice; both must match exactly. The checker cannot be the person who initiated the record
     * or recorded the evidence.
     */
    public function confirmEvidence(int $id, array $data): PayTransaction
    {
        $this->tables();
        $tenant = $this->access->id();
        return DB::transaction(function () use ($id, $data, $tenant) {
            $p = $this->lock($tenant, $id);
            $this->access->manage('payments.settlements.confirm', (int) $p->branch_id);
            $policy = $this->policyFor($p);
            abort_unless($policy['checker'] === 'independent_user', 422, 'Provider channels are settled only by verified provider evidence.');
            if ($p->settlement_status !== 'evidence_recorded') {
                abort_unless(in_array($p->settlement_status, ['settled', 'journal_pending', 'journal_posted', 'completed'], true)
                    && (int) $p->evidence_confirmed_by === (int) auth()->id(), 422, 'There is no recorded evidence awaiting confirmation.');
                return $p; // Retry by the same checker.
            }
            $facts = $this->sources->facts((string) $p->source_type, (int) $p->source_id, true);
            $me = (int) auth()->id();
            if ($me === (int) $p->evidence_recorded_by || ($facts['initiated_by'] && $me === $facts['initiated_by'])) {
                abort(403, 'The checker must be independent of the person who initiated the record and recorded the evidence.');
            }
            if (trim((string) $data['reference']) !== $p->evidence_reference || !Decimal::isValid($data['amount']) || !Decimal::eq($data['amount'], $p->amount)) {
                throw ValidationException::withMessages(['reference' => 'The re-keyed reference and amount do not match the recorded evidence.']);
            }
            $this->assertMatchesSource($p, $facts);
            DB::table('pay_transactions')->where('id', $p->id)->update([
                'status' => 'completed', 'completed_at' => now(), 'provider_reference' => $p->provider_reference ?? $p->evidence_reference,
                'settlement_status' => 'settled', 'evidence_confirmed_by' => $me, 'evidence_confirmed_at' => now(),
                'failure_reason' => null, 'settlement_error' => null, 'updated_at' => now(),
            ]);
            if ($p->cashbox_id) {
                DB::table('acc_cash_movements')->insert([
                    'tenant_id' => $tenant, 'branch_id' => $p->branch_id, 'cashbox_id' => $p->cashbox_id,
                    'movement_type' => $p->direction === 'inbound' ? 'receipt' : 'payment', 'amount' => $p->amount,
                    'reference' => $p->transaction_number, 'journal_entry_id' => null, 'initiated_by' => $p->evidence_recorded_by,
                    'approved_by' => $me, 'posted_at' => null, 'status' => 'pending_journal', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->access->record('settlement.evidence_confirmed', 'pay_transactions', $p->id, ['settlement_status' => 'evidence_recorded'],
                ['settlement_status' => 'settled', 'evidence_reference' => $p->evidence_reference]);
            return $p->fresh();
        }, 3);
    }

    /**
     * Provider channel. Called by the callback endpoint after the adapter verified the event against the
     * integration's contract. Returns the processing outcome recorded on the webhook event.
     */
    public function providerEvent(TenantIntegration $integration, VerifiedProviderEvent $event): array
    {
        $this->tables();
        $tenant = $this->access->id();
        return DB::transaction(function () use ($integration, $event, $tenant) {
            $p = PayTransaction::query()->where('tenant_id', $tenant)->where('uuid', $event->reference)->lockForUpdate()->first();
            if (!$p || (int) $p->integration_id !== (int) $integration->id) {
                return ['status' => 'unmatched', 'reason' => 'No settlement instruction of this integration has that reference.', 'payment_id' => null];
            }
            $mismatch = !Decimal::eq($event->amount, $p->amount) || strtoupper($event->currency) !== strtoupper($p->currency_code)
                || $event->direction !== $p->direction;
            if ($mismatch) {
                $this->exception($p, 'Provider reported ' . $event->direction . ' ' . $event->amount . ' ' . $event->currency . ' for this instruction.');
                return ['status' => 'mismatch', 'reason' => 'Amount, currency or direction differs from the instruction.', 'payment_id' => $p->id];
            }
            if ($event->type === 'payment.failed') {
                if (in_array($p->settlement_status, self::OPEN, true)) {
                    DB::table('pay_transactions')->where('id', $p->id)->update(['status' => 'failed', 'settlement_status' => 'failed',
                        'failure_reason' => mb_substr((string) $event->failureReason, 0, 1000), 'settlement_key' => null, 'updated_at' => now()]);
                    $this->access->record('settlement.provider_failed', 'pay_transactions', $p->id, null, ['event' => $event->eventId]);
                    return ['status' => 'processed', 'reason' => null, 'payment_id' => $p->id];
                }
                if ($p->settlement_status === 'failed') {
                    return ['status' => 'duplicate', 'reason' => null, 'payment_id' => $p->id];
                }
                $this->exception($p, 'Provider reported failure after the settlement was confirmed (event ' . $event->eventId . ').');
                return ['status' => 'conflict', 'reason' => 'Failure reported after success.', 'payment_id' => $p->id];
            }
            // payment.succeeded
            if ($p->status === 'completed') {
                if ($p->provider_reference === $event->providerReference) {
                    return ['status' => 'duplicate', 'reason' => null, 'payment_id' => $p->id];
                }
                $this->exception($p, 'Second success with a different provider reference ' . $event->providerReference . '.');
                return ['status' => 'conflict', 'reason' => 'Conflicting provider reference.', 'payment_id' => $p->id];
            }
            if ($p->settlement_status === 'failed') {
                $this->exception($p, 'Provider reported success after a verified failure (late callback ' . $event->eventId . ').');
                return ['status' => 'conflict', 'reason' => 'Success reported after failure.', 'payment_id' => $p->id];
            }
            $taken = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('provider', $p->provider)
                ->where('provider_reference', $event->providerReference)->where('id', '<>', $p->id)->exists();
            if ($taken) {
                $this->exception($p, 'Provider reference ' . $event->providerReference . ' already settles another instruction.');
                return ['status' => 'conflict', 'reason' => 'Provider reference reused.', 'payment_id' => $p->id];
            }
            $facts = $this->sources->facts((string) $p->source_type, (int) $p->source_id, true);
            $this->assertMatchesSource($p, $facts);
            DB::table('pay_transactions')->where('id', $p->id)->update([
                'status' => 'completed', 'completed_at' => now(), 'provider_reference' => $event->providerReference,
                'settlement_status' => 'settled', 'evidence_type' => 'signed_callback', 'evidence_reference' => $event->providerReference,
                'evidence_confirmed_at' => now(), 'failure_reason' => null, 'updated_at' => now(),
            ]);
            $this->access->record('settlement.provider_confirmed', 'pay_transactions', $p->id, ['status' => $p->status],
                ['status' => 'completed', 'provider_reference' => $event->providerReference, 'event' => $event->eventId]);
            return ['status' => 'processed', 'reason' => null, 'payment_id' => $p->id];
        }, 3);
    }

    /** Accounting maker builds the domain journal draft from the GL mapping; the journal workflow takes over. */
    public function prepareJournal(int $id, string $postingDate): int
    {
        $this->tables();
        $tenant = $this->access->id();
        $p = $this->lock($tenant, $id, false);
        $this->access->manage('accounting.journals.create', (int) $p->branch_id);
        abort_unless(in_array($p->settlement_status, ['settled', 'journal_pending'], true), 422, 'Only a confirmed settlement can be journalised.');
        $facts = $this->sources->facts((string) $p->source_type, (int) $p->source_id);
        $policy = $this->policyFor($p);
        $channel = $this->channelGl($p, $policy, $tenant);
        return DB::transaction(function () use ($p, $facts, $channel, $postingDate, $tenant) {
            $components = DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('source_module', 'settlement')
                ->where('source_type', $p->source_type)->where('source_id', $p->source_id)->whereNull('reversed_by_id')->exists()
                ? null // Retry: the live draft is returned as it is.
                : $this->sources->journalComponents($facts);
            $journal = $this->domainJournals->draft([
                'source_module' => 'settlement', 'source_type' => (string) $p->source_type, 'source_id' => (int) $p->source_id,
                'event' => $facts['event'], 'branch_id' => (int) $p->branch_id, 'amount' => (string) ($facts['journal_amount'] ?? $p->amount),
                'components' => $components ?? [['event' => $facts['event'], 'amount' => (string) ($facts['journal_amount'] ?? $p->amount)]],
                'currency' => (string) $p->currency_code, 'posting_date' => $postingDate,
                'description' => $facts['description'] . ' — ' . $p->transaction_number . ' (' . ($p->provider_reference ?? $p->evidence_reference) . ')',
                'product_type' => $facts['product_type'], 'product_id' => $facts['product_id'],
                'overrides' => ['channel' => $channel] + $facts['overrides'], 'client_id' => $facts['client_id'],
                'loan_id' => $facts['loan_id'], 'prefix' => 'STL',
            ]);
            $locked = $this->lock($tenant, (int) $p->id);
            if ($locked->settlement_status === 'settled') {
                DB::table('pay_transactions')->where('id', $p->id)->update(['journal_entry_id' => $journal, 'settlement_status' => 'journal_pending', 'updated_at' => now()]);
                $this->access->record('settlement.journal_prepared', 'pay_transactions', $p->id, null, ['journal_entry_id' => $journal]);
            }
            return $journal;
        }, 3);
    }

    /** Inside the posting transaction (JournalWorkflowService::post). */
    public function journalPosted(object $journal): void
    {
        $p = DB::table('pay_transactions')->where('tenant_id', $journal->tenant_id)->where('journal_entry_id', $journal->id)->lockForUpdate()->first();
        if (!$p) {
            return;
        }
        abort_unless($p->settlement_status === 'journal_pending', 422,
            'The settlement behind this journal is ' . str_replace('_', ' ', (string) $p->settlement_status) . '; resolve it before posting.');
        DB::table('pay_transactions')->where('id', $p->id)->update(['settlement_status' => 'journal_posted', 'updated_at' => now()]);
        if ($p->cashbox_id) {
            DB::table('acc_cash_movements')->where('tenant_id', $p->tenant_id)->where('cashbox_id', $p->cashbox_id)
                ->where('reference', $p->transaction_number)->whereNull('journal_entry_id')
                ->update(['journal_entry_id' => $journal->id, 'posted_at' => now(), 'status' => 'posted', 'updated_at' => now()]);
        }
    }

    /**
     * After the posting transaction committed. A refusal by the business record never undoes the posted journal:
     * a permission refusal leaves the settlement at journal_posted for an authorised user; any other refusal is an
     * exception for reconciliation.
     */
    public function completeAfterPosting(object $journal): void
    {
        $p = DB::table('pay_transactions')->where('tenant_id', $journal->tenant_id)->where('journal_entry_id', $journal->id)->first();
        if (!$p || $p->settlement_status !== 'journal_posted') {
            return;
        }
        try {
            $this->complete((int) $p->id);
        } catch (HttpException $e) {
            $this->note((int) $p->id, $e->getStatusCode() === 403 ? 'journal_posted' : 'exception',
                $e->getStatusCode() === 403 ? 'Awaiting completion by a user authorised for the ' . $p->source_type . ' record.' : $e->getMessage());
        } catch (ValidationException $e) {
            $this->note((int) $p->id, 'exception', implode(' ', collect($e->errors())->flatten()->all()));
        } catch (\Throwable $e) {
            // Phase 7: an unexpected failure (deadlock, lost connection) must not turn a posted journal into an error page.
            // complete() rolled its own transaction back; the settlement stays journal_posted and can be completed again.
            report($e);
            $this->note((int) $p->id, 'journal_posted', 'Completion failed (' . class_basename($e) . '); complete the settlement again.');
        }
    }

    /**
     * An independent checker closes an investigation: a disputed settlement returns to settled (or journal pending),
     * an exception raised before confirmation returns to the evidence step. Ledger effects are never changed here.
     */
    public function resolve(int $id, string $note): PayTransaction
    {
        $this->tables();
        $tenant = $this->access->id();
        return DB::transaction(function () use ($id, $note, $tenant) {
            $p = $this->lock($tenant, $id);
            $this->access->manage('payments.settlements.confirm', (int) $p->branch_id);
            abort_if(in_array((int) auth()->id(), array_filter([(int) $p->evidence_recorded_by, (int) $p->initiated_by]), true), 403,
                'The checker resolving an investigation must be independent of the initiator and the evidence recorder.');
            $to = match (true) {
                $p->settlement_status === 'disputed' => $p->journal_entry_id ? 'journal_pending' : 'settled',
                $p->settlement_status === 'exception' && !$p->journal_entry_id && $p->status !== 'completed' && $p->status !== 'failed'
                    => $p->evidence_recorded_by ? 'evidence_recorded' : 'awaiting_evidence',
                default => null,
            };
            abort_unless($to !== null, 422, 'Only a disputed settlement or an exception raised before confirmation can be resolved here.');
            DB::table('pay_transactions')->where('id', $p->id)->update(['settlement_status' => $to, 'settlement_error' => null, 'updated_at' => now()]);
            $this->access->record('settlement.resolved', 'pay_transactions', $p->id,
                ['settlement_status' => $p->settlement_status, 'settlement_error' => $p->settlement_error], ['settlement_status' => $to, 'note' => $note]);
            return $p->fresh();
        }, 3);
    }

    /** Completes the business record from a posted settlement journal. Retry-safe. */
    public function complete(int $id): PayTransaction
    {
        $this->tables();
        $tenant = $this->access->id();
        $p = PayTransaction::query()->where('tenant_id', $tenant)->findOrFail($id);
        abort_unless(in_array((int) $p->branch_id, $this->access->accessibleBranchIds(), true), 404);
        if ($p->settlement_status === 'completed') {
            return $p;
        }
        abort_unless(in_array($p->settlement_status, ['journal_posted', 'exception'], true) && $p->journal_entry_id, 422,
            'The settlement journal must be posted before the record can be completed.');
        DB::table('pay_transactions')->where('id', $p->id)->increment('settlement_attempts');
        // Phase 7: the business record, its balances, the settlement status and the audit entries commit together.
        // The payment row is locked first, so a second completion waits and then sees 'completed'.
        DB::transaction(function () use ($tenant, $p) {
            $locked = $this->lock($tenant, (int) $p->id);
            if ($locked->settlement_status === 'completed') {
                return;
            }
            abort_unless(in_array($locked->settlement_status, ['journal_posted', 'exception'], true) && $locked->journal_entry_id, 422,
                'The settlement journal must be posted before the record can be completed.');
            $this->sources->finalize((string) $locked->source_type, (int) $locked->source_id, (int) $locked->id, (int) $locked->journal_entry_id,
                (string) ($locked->provider_reference ?? $locked->evidence_reference));
            DB::table('pay_transactions')->where('id', $locked->id)->update(['settlement_status' => 'completed', 'settlement_error' => null, 'updated_at' => now()]);
            $this->access->record('settlement.completed', 'pay_transactions', $locked->id, ['settlement_status' => $locked->settlement_status], ['settlement_status' => 'completed']);
        }, 3);
        return $p->fresh();
    }

    /**
     * Consistency checks shown on the settlement screen: payment, journal, balances, cash movement, source record
     * and compensating reversals agree.
     *
     * @return list<array{check:string,ok:bool,detail:string}>
     */
    public function integrity(PayTransaction $p): array
    {
        $tenant = $this->access->id();
        $checks = [];
        $add = function (string $check, bool $ok, string $detail) use (&$checks) { $checks[] = compact('check', 'ok', 'detail'); };
        $journal = $p->journal_entry_id ? DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('id', $p->journal_entry_id)->first() : null;
        $add('Payment completed', $p->status === 'completed', (string) $p->status);
        $add('Journal posted', (bool) ($journal && $journal->status === 'posted'), $journal ? $journal->journal_number . ' ' . $journal->status : 'none');
        if ($journal) {
            $lines = DB::table('acc_journal_lines')->where('tenant_id', $tenant)->where('journal_entry_id', $journal->id)->get();
            $debit = Decimal::fmt(Decimal::add(...$lines->pluck('debit')->all() ?: ['0']));
            $credit = Decimal::fmt(Decimal::add(...$lines->pluck('credit')->all() ?: ['0']));
            // A multi-component journal (loan disbursement with withheld fees) moves the payment on its channel lines only.
            $moved = DomainJournalService::channelAmount($journal) ?? $debit;
            $add('Journal lines balance and the channel lines equal the payment', Decimal::eq($debit, $credit) && Decimal::eq($moved, $p->amount),
                "debit {$debit}, credit {$credit}, channel {$moved}, payment {$p->amount}");
            $add('Journal references the source record', $journal->source_type === $p->source_type && (int) $journal->source_id === (int) $p->source_id,
                $journal->source_type . '#' . $journal->source_id);
            if ($journal->status === 'posted') {
                $missing = $lines->pluck('account_id')->unique()->filter(fn ($a) => !DB::table('acc_account_balances')->where('tenant_id', $tenant)
                    ->where('account_id', $a)->where('branch_id', $journal->branch_id)->exists())->count();
                $add('Account balances updated for every line', $missing === 0, $missing . ' account(s) without a balance row');
            }
            if ($journal->reversed_by_id) {
                $add('Compensating reversal posted', DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('id', $journal->reversed_by_id)->value('status') === 'posted',
                    'reversal journal #' . $journal->reversed_by_id);
            }
        }
        if ($p->cashbox_id) {
            $movement = DB::table('acc_cash_movements')->where('tenant_id', $tenant)->where('cashbox_id', $p->cashbox_id)->where('reference', $p->transaction_number)->first();
            $add('Cash movement recorded', (bool) $movement && (!$journal || $journal->status !== 'posted' || (int) $movement->journal_entry_id === (int) $journal->id),
                $movement ? $movement->movement_type . ' ' . $movement->status : 'none');
        }
        if ($p->settlement_status === 'completed') {
            $link = $this->sourceLink($p);
            $add('Source record links this payment and journal', $link['ok'], $link['detail']);
        }
        return $checks;
    }

    private function sourceLink(PayTransaction $p): array
    {
        $tenant = $this->access->id();
        [$table, $payCol, $jCol, $status] = match ($p->source_type) {
            'loan_disbursement' => ['loan_disbursements', 'payment_transaction_id', 'journal_entry_id', 'completed'],
            'loan_repayment' => ['loan_repayments', 'payment_transaction_id', 'journal_entry_id', 'posted'],
            'loan_recovery' => ['loan_recoveries', 'payment_transaction_id', 'journal_entry_id', 'posted'],
            'savings_deposit', 'savings_withdrawal' => ['savings_transactions', 'payment_transaction_id', 'journal_entry_id', 'posted'],
            'payment_refund' => ['pay_refunds', 'payment_transaction_out_id', null, 'completed'],
            'expense_payment' => ['acc_expenses', 'payment_transaction_id', 'journal_entry_id', 'paid'],
            default => [null, null, null, null],
        };
        if (!$table) {
            return ['ok' => false, 'detail' => 'unknown source'];
        }
        $r = DB::table($table)->where('tenant_id', $tenant)->where('id', $p->source_id)->first();
        $ok = $r && $r->status === $status && (int) $r->{$payCol} === (int) $p->id && (!$jCol || (int) $r->{$jCol} === (int) $p->journal_entry_id);
        return ['ok' => (bool) $ok, 'detail' => $r ? $table . '#' . $r->id . ' ' . $r->status : 'missing'];
    }

    private function channelGl(PayTransaction $p, array $policy, int $tenant): int
    {
        $gl = match ($policy['account']) {
            'cashbox' => DB::table('acc_cashboxes')->where('tenant_id', $tenant)->where('id', $p->cashbox_id)->value('gl_account_id'),
            'bank_account' => DB::table('acc_bank_accounts')->where('tenant_id', $tenant)->where('id', $p->bank_account_id)->value('gl_account_id'),
            'integration' => (function () use ($tenant, $p) {
                $config = DB::table('tenant_integrations')->where('tenant_id', $tenant)->where('id', $p->integration_id)->value('configuration');
                $config = is_string($config) ? json_decode($config, true) : $config;
                return is_array($config) ? ($config['clearing_gl_account_id'] ?? null) : null;
            })(),
            default => null,
        };
        if (!$gl) {
            throw ValidationException::withMessages(['channel' => 'The settlement channel has no GL account configured.']);
        }
        return (int) $gl;
    }

    private function assertMatchesSource(object $p, array $facts): void
    {
        $ok = (int) $p->branch_id === $facts['branch_id'] && Decimal::eq($p->amount, $facts['amount'])
            && strtoupper($p->currency_code) === $facts['currency'] && $p->direction === $facts['direction']
            && $p->purpose === $facts['purpose'] && ($facts['client_id'] === null || (int) $p->client_id === $facts['client_id']);
        if (!$ok) {
            throw ValidationException::withMessages(['source' => 'The business record changed since the settlement was opened; it no longer matches.']);
        }
        if (!$facts['settleable']) {
            throw ValidationException::withMessages(['source' => 'The business record is no longer awaiting settlement (status ' . $facts['status'] . ').']);
        }
    }

    private function policyFor(object $p): array
    {
        $type = DB::table('pay_methods')->where('tenant_id', $p->tenant_id)->where('id', $p->method_id)->value('method_type');
        return $this->channel((string) $type);
    }

    private function lock(int $tenant, int $id, bool $lock = true): PayTransaction
    {
        $q = PayTransaction::query()->where('tenant_id', $tenant)->whereNotNull('settlement_status')->whereKey($id);
        $p = ($lock ? $q->lockForUpdate() : $q)->first();
        abort_unless($p && in_array((int) $p->branch_id, $this->access->accessibleBranchIds(), true), 404);
        return $p;
    }

    /**
     * Records conflicting evidence. Before confirmation it is an exception; after confirmation but before the journal
     * is posted the settlement is disputed, which blocks journal drafting and posting until an independent checker
     * resolves it. After posting, the posted ledger is never altered here: the conflict is recorded for a
     * compensating reversal through the journal workflow.
     */
    private function exception(object $p, string $reason): void
    {
        $status = match (true) {
            in_array($p->settlement_status, self::OPEN, true), $p->settlement_status === 'failed' => 'exception',
            in_array($p->settlement_status, ['settled', 'journal_pending'], true) => 'disputed',
            default => $p->settlement_status,
        };
        DB::table('pay_transactions')->where('id', $p->id)->update(['settlement_error' => mb_substr($reason, 0, 2000),
            'settlement_status' => $status, 'updated_at' => now()]);
        $this->access->record('settlement.exception', 'pay_transactions', $p->id, null, ['reason' => $reason]);
    }

    private function note(int $id, string $status, string $message): void
    {
        DB::table('pay_transactions')->where('id', $id)->update(['settlement_status' => $status, 'settlement_error' => mb_substr($message, 0, 2000), 'updated_at' => now()]);
    }

    private function tables(): void
    {
        app(\App\Services\Payments\PaymentsAccess::class)->transactionalTables(['pay_transactions', 'acc_journal_entries', 'acc_cash_movements']);
    }
}
