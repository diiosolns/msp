<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Savings product records: abilities map to catalogue codes; see ChecksTenantAccess. */
class SavingsProductPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'savings.products.view', 'view' => 'savings.products.view', 'create' => 'savings.products.create', 'update' => 'savings.products.update', 'delete' => null]; }
}
