<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loans\LoanAccount;
use App\Models\Loans\LoanApplication;
use App\Services\Loans\LoanDisbursementService;
use App\Support\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Backward-compatible application-based initiation controller.
 * This never claims a payment was completed; it only creates an instruction.
 * The supplied resource route uses LoanDisbursementRegisterController instead.
 */
class LoanDisbursementController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanDisbursementService $service
    ) {}

    public function store(Request $request, LoanApplication $application): RedirectResponse
    {
        $this->access->manage('loans.disbursements.create');
        abort_unless((int) $application->tenant_id === (int) $this->access->id(), 404);
        $data = $request->validate([
            'payment_method' => ['required', 'string', 'max:80'],
            'destination_reference' => ['nullable', 'string', 'max:255'],
        ]);
        $loan = LoanAccount::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->service->accessibleBranchIds())
            ->where('application_id', $application->id)->firstOrFail();
        $record = $this->service->initiate($loan, $data);
        return redirect()->route('loans.disbursements.show', $record->id)
            ->with('success', 'Disbursement instruction created; no funds have been transferred.');
    }
}
