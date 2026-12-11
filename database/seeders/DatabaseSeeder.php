<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * `php artisan db:seed` installs reference data only: permission catalogue, default institution
 * roles and settings (MicrofinanceBootstrapSeeder). No tenant, user, client or money row is created.
 *
 * Development sample data (including sample financial rows) is never loaded by default (V1-D08).
 * It runs only when MF_SEED_DEVELOPMENT_DATA=true AND the environment is local or testing:
 *   MF_SEED_DEVELOPMENT_DATA=true php artisan db:seed --class=Database\\Seeders\\DatabaseSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(MicrofinanceBootstrapSeeder::class);

        if ((bool) config('microfinance_access.seed_development_data', false)) {
            if (!app()->environment(['local', 'testing'])) {
                throw new RuntimeException('Development sample data may only be seeded in local or testing environments.');
            }
            $this->call(Development\ComprehensiveDevelopmentSeeder::class);
        }
    }
}
