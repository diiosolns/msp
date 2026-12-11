<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Loan application records: abilities map to catalogue codes; see ChecksTenantAccess. */
class LoanApplicationPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'loans.applications.view', 'view' => 'loans.applications.view', 'create' => 'loans.applications.create', 'update' => 'loans.applications.update', 'delete' => null]; }
}
