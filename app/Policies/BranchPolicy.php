<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Branch records: abilities map to catalogue codes; see ChecksTenantAccess. */
class BranchPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'branches.view', 'view' => 'branches.view', 'create' => 'branches.create', 'update' => 'branches.update', 'delete' => null]; }
}
