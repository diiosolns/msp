<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Default: existing sys_* tables, optional existing settings, optional platform Spatie. */
final class MicrofinanceBootstrapSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MicrofinancePermissionSeeder::class,
            MicrofinanceTenantRoleSeeder::class,
            MicrofinanceSettingsSeeder::class,
            MicrofinancePlatformSpatieSeeder::class,
        ]);
    }
}
