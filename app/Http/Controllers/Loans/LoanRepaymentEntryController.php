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
     * POST loans/repayments/{repayment}/reverse (V1-D02).
     * A posted repayment is reversed only after its journal has been reversed and the reversal
     * journal has been approved and posted through the accounting maker-checker workflow. The
     * handler never creates or posts journals itself; LoanRepaymentService::reverseConfirmed
     * verifies the link, balance and currency and rolls the allocations back atomically.
     */
    public function reverse(Request $request, int $repayment): RedirectResponse
    {
        $this->access->manage('loans.repayments.reverse');
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $record = $this->service->accessibleRepayment($repayment);
        $this->access->manage('loans.repayments.reverse', (int) $record->branch_id);
        $reversalJournalId = \Illuminate\Support\Facades\DB::table('acc_journal_entries')
            ->where('tenant_id', $this->access->id())->where('id', $record->journal_entry_id)->value('reversed_by_id');
        if (!$reversalJournalId) {
            throw \Illuminate\Validation\ValidationException::withMessages(['reason' =>
                'Reverse the repayment journal in Accounting first; the repayment can be reversed once that reversal journal is approved and posted.']);
        }
        $reversal = $this->service->reverseConfirmed($repayment, (int) $reversalJournalId, $data['reason']);
        return redirect()->route('loans.repayments.show', $reversal->id)
            ->with('success', 'Repayment reversed against the posted reversal journal.');
    }
}
