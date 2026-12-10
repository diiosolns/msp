<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Optional: run only after confirming the exact country/currency table schema. */
final class MicrofinanceReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('microfinance_access.reference_data', []) as $table => $rows) {
            if (!Schema::hasTable($table) || !Schema::hasColumns($table, ['code', 'name'])) {
                $this->command?->warn("Skipped {$table}: expected code and name columns not present.");
                continue;
            }
            foreach ($rows as $item) {
                if (DB::table($table)->where('code', $item['code'])->exists()) continue;
                $data = ['code' => $item['code'], 'name' => $item['name']];
                foreach (['symbol', 'decimal_places'] as $optional) {
                    if (isset($item[$optional]) && Schema::hasColumn($table, $optional)) $data[$optional] = $item[$optional];
                }
                if (Schema::hasColumn($table, 'created_at')) $data['created_at'] = now();
                if (Schema::hasColumn($table, 'updated_at')) $data['updated_at'] = now();
                DB::table($table)->insertOrIgnore($data);
            }
            $this->command?->info("Seeded reference entries for {$table} (without overwriting existing rows).");
        }
    }
}
