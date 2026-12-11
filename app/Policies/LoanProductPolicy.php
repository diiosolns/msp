<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Loan product records: abilities map to catalogue codes; see ChecksTenantAccess. */
class LoanProductPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'loans.products.view', 'view' => 'loans.products.view', 'create' => 'loans.products.create', 'update' => 'loans.products.update', 'delete' => null]; }
}
