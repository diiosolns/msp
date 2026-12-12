<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Default: permission catalogue and institution role definitions in sys_* tables, optional platform Spatie roles. */
final class MicrofinanceBootstrapSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MicrofinancePermissionSeeder::class,
            MicrofinanceTenantRoleSeeder::class,
            MicrofinancePlatformSpatieSeeder::class,
        ]);
    }
}
