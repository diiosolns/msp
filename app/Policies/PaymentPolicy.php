<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Payment transaction (state changes come from the provider workflow) records: abilities map to catalogue codes; see ChecksTenantAccess. */
class PaymentPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'payments.view', 'view' => 'payments.view', 'create' => null, 'update' => null, 'delete' => null]; }
}
