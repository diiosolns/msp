<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Seeders\ExistingAccessSchema;
use App\Support\Seeders\PermissionCatalogue;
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

        $now = now();
        $created = 0;
        foreach (PermissionCatalogue::all() as $code => $item) {
            if (DB::table('sys_permissions')->where('code', $code)->exists()) continue;
            DB::table('sys_permissions')->insert([
                'code' => $code,
                'module' => $item['module'],
                'description' => $item['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $created++;
        }
        $this->command?->info("sys_permissions: {$created} new permission codes.");
    }
}
