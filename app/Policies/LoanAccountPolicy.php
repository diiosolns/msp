<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Loan account (opened only by the approval/disbursement workflow) records: abilities map to catalogue codes; see ChecksTenantAccess. */
class LoanAccountPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'loans.accounts.view', 'view' => 'loans.accounts.view', 'create' => null, 'update' => null, 'delete' => null]; }
}
