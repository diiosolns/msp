<?php

namespace Database\Seeders;

use Database\Seeders\Development\ComprehensiveDevelopmentSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ComprehensiveDevelopmentSeeder::class);
    }
}
