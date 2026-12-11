<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Client records: abilities map to catalogue codes; see ChecksTenantAccess. */
class ClientPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'clients.view', 'view' => 'clients.view', 'create' => 'clients.create', 'update' => 'clients.update', 'delete' => null]; }
}
