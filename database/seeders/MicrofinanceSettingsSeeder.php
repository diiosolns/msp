<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Seeds non-sensitive, global defaults only; never replaces existing values. */
final class MicrofinanceSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $table = 'settings';
        $required = ['group', 'key', 'value', 'is_sensitive'];
        if (!Schema::hasTable($table) || !Schema::hasColumns($table, $required)) {
            $this->command?->warn('Skipped settings defaults: settings(group,key,value,is_sensitive) is not available.');
            return;
        }
        foreach (config('microfinance_access.settings', []) as $key => $value) {
            $exists = DB::table($table)->where('key', $key)->exists();
            if ($exists) continue;
            $row = ['group' => explode('.', $key)[0], 'key' => $key,
                    'value' => (string) $value, 'is_sensitive' => 0];
            if (Schema::hasColumn($table, 'created_at')) $row['created_at'] = now();
            if (Schema::hasColumn($table, 'updated_at')) $row['updated_at'] = now();
            DB::table($table)->insertOrIgnore($row);
        }
        $this->command?->info('Inserted missing global non-sensitive settings defaults.');
    }
}
