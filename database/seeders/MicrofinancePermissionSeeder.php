<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Seeders\ExistingAccessSchema;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Global catalogue; never creates Spatie tables or duplicates tenant permissions. */
final class MicrofinancePermissionSeeder extends Seeder
{
    public function run(): void
    {
        ExistingAccessSchema::check([
            'sys_permissions' => ['id', 'code', 'module', 'description', 'created_at', 'updated_at'],
        ]);
        ExistingAccessSchema::assertNoDuplicates('sys_permissions', ['code']);

        $created = app(\App\Services\Access\TenantRoleProvisioner::class)->syncCatalogue();
        $this->command?->info("sys_permissions: {$created} new permission codes.");
    }
}
