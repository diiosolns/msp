<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Loan repayment (posting and reversal go through the settlement workflow) records: abilities map to catalogue codes; see ChecksTenantAccess. */
class LoanRepaymentPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'loans.repayments.view', 'view' => 'loans.repayments.view', 'create' => 'loans.repayments.create', 'update' => null, 'delete' => null]; }
}
