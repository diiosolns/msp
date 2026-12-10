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
        $this->access->manage('loans.update');
        $loanIds = $this->service->accessibleBranchIds();
        $loans = LoanAccount::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $loanIds)
            ->whereIn('status', ['active', 'overdue', 'in_arrears'])
            ->with('client')->orderBy('loan_number')->limit(500)->get();
        $selectedLoan = $request->filled('loan_id') ? (int) $request->query('loan_id') : null;
        if ($selectedLoan) $this->service->accessibleLoan($selectedLoan, 'loans.update');
        return view('loans.repayments.create', [
            'loans' => $loans, 'selectedLoan' => $selectedLoan,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('loans.update');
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
}
