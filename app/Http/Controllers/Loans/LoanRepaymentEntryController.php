<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loans\LoanAccount;
use App\Services\Loans\LoanRepaymentService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Only creates a pending entry; settlement posting is a trusted backend operation. */
class LoanRepaymentEntryController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanRepaymentService $service
    ) {}

    public function create(Request $request): View
    {
        $this->access->manage('loans.repayments.create');
        $loanIds = $this->service->accessibleBranchIds();
        $loans = LoanAccount::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $loanIds)
            ->whereIn('status', ['active', 'overdue', 'in_arrears'])
            ->with('client')->orderBy('loan_number')->limit(500)->get();
        $selectedLoan = $request->filled('loan_id') ? (int) $request->query('loan_id') : null;
        if ($selectedLoan) $this->service->accessibleLoan($selectedLoan, 'loans.repayments.create');
        return view('loans.repayments.create', [
            'loans' => $loans, 'selectedLoan' => $selectedLoan,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('loans.repayments.create');
        $data = $request->validate([
            'loan_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4', 'max:999999999999'],
            'payment_method' => ['required', 'string', 'max:60', Rule::in(['cash', 'bank_transfer', 'mobile_money', 'card', 'cheque'])],
            'value_date' => ['required', 'date', 'before_or_equal:today'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $repayment = $this->service->createPending($data);
        return redirect()->route('loans.repayments.show', $repayment->id)
            ->with('success', 'Repayment instruction recorded as pending. It is not posted until settlement and accounting are confirmed.');
    }

    /**
     * POST loans/repayments/{repayment}/reverse (V1-D02, Phase 6).
     * Two steps, one action, driven by the state of the repayment's journal:
     *  1. maker: no reversal yet -> a compensating reversal draft of the repayment's journal is prepared through the
     *     accounting workflow (needs loans.repayments.reverse and accounting journal creation). Only the latest
     *     posted receipt of the loan can be reversed, so allocations unwind in order.
     *  2. checker: another user posts that reversal journal in Accounting; the posting hook then restores the
     *     schedule, balances, penalties and the loan status exactly once. If the poster could not apply it (no loan
     *     permission), this action applies it against the posted reversal journal.
     * The handler never posts journals itself and never accepts journal ids from the browser.
     */
    public function reverse(Request $request, int $repayment): RedirectResponse
    {
        $this->access->manage('loans.repayments.reverse');
        $record = $this->service->accessibleRepayment($repayment);
        $this->access->manage('loans.repayments.reverse', (int) $record->branch_id);
        $journal = $record->journal_entry_id ? \Illuminate\Support\Facades\DB::table('acc_journal_entries')
            ->where('tenant_id', $this->access->id())->where('id', $record->journal_entry_id)->first() : null;
        if ($record->status === 'reversed') {
            return redirect()->route('loans.repayments.show', $record->reversed_by_repayment_id ?: $record->id)
                ->with('success', 'This repayment is already reversed.');
        }
        if ($record->status !== 'posted' || !$journal) {
            throw ValidationException::withMessages(['reason' => 'Only a posted repayment with its journal can be reversed.']);
        }
        if ($journal->reversed_by_id) {
            $reversal = $this->service->reverseConfirmed($repayment, (int) $journal->reversed_by_id,
                (string) (\Illuminate\Support\Facades\DB::table('acc_journal_entries')->where('id', $journal->reversed_by_id)->value('reversal_reason')
                    ?: $request->input('reason', 'Repayment journal reversed in Accounting')));
            return redirect()->route('loans.repayments.show', $reversal->id)
                ->with('success', 'Repayment reversed against the posted reversal journal.');
        }
        $draft = \Illuminate\Support\Facades\DB::table('acc_journal_entries')->where('tenant_id', $this->access->id())
            ->where('source_module', 'accounting')->where('source_type', 'reversal_draft')->where('source_id', $journal->id)->first();
        if ($draft) {
            throw ValidationException::withMessages(['reason' => 'A reversal journal (' . $draft->journal_number . ', ' . $draft->status
                . ') already awaits an independent checker in Accounting.']);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        if (\App\Models\Loans\LoanRepayment::query()->where('tenant_id', $this->access->id())->where('loan_id', $record->loan_id)
            ->where('status', 'posted')->where('id', '>', $record->id)->exists()) {
            throw ValidationException::withMessages(['reason' => 'Reverse newer repayments of this loan first to preserve allocation integrity.']);
        }
        $draftId = app(\App\Services\Accounting\JournalService::class)->prepareReversal((int) $journal->id,
            Request::create('', 'POST', ['reason' => 'Loan repayment ' . $record->receipt_number . ': ' . $data['reason'],
                'posting_date' => now()->toDateString()]));
        $this->access->record('loan.repayment.reversal_requested', 'loan_repayments', $record->id, null,
            ['reversal_journal_id' => $draftId, 'reason' => $data['reason']]);
        return redirect()->route('accounting.journals.show', $draftId)
            ->with('success', 'Reversal journal drafted. Submit it to an independent checker; the repayment is reversed when it is posted.');
    }
}
