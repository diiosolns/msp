<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Savings account records: abilities map to catalogue codes; see ChecksTenantAccess. */
class SavingsAccountPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'savings.accounts.view', 'view' => 'savings.accounts.view', 'create' => 'savings.accounts.create', 'update' => null, 'delete' => null]; }
}
