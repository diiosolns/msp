<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\Access\PlatformPermissionResolver;
use Illuminate\Database\Seeder;

/**
 * Platform role definitions (decision D-5) in the existing Spatie tables: inserts missing platform permissions,
 * roles and grants only; never deletes and never assigns a role to a user.
 */
final class MicrofinancePlatformSpatieSeeder extends Seeder
{
    public function run(): void
    {
        PlatformPermissionResolver::provision();
        $this->command?->info('Platform roles: '.implode(', ', array_keys(PlatformPermissionResolver::definitions())).'.');
    }
}
