<?php
namespace App\Policies;

use App\Policies\Concerns\ChecksTenantAccess;

/** Journal entry records: abilities map to catalogue codes; see ChecksTenantAccess. */
class JournalPolicy
{
    use ChecksTenantAccess;

    protected function codes(): array { return ['viewAny' => 'accounting.journals.view', 'view' => 'accounting.journals.view', 'create' => 'accounting.journals.create', 'update' => 'accounting.journals.create', 'delete' => null]; }
}
