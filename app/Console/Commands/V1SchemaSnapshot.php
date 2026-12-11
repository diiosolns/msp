<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Database\SchemaAudit;
use App\Services\Database\SchemaInspector;
use Illuminate\Console\Command;

/** Writes the reference schema from a FRESH install of the release migrations (never from production). */
final class V1SchemaSnapshot extends Command
{
    protected $signature = 'v1:schema-snapshot {--output= : Path (default database/schema/v1_release_schema.json)}';
    protected $description = 'Snapshot tables, columns, indexes and foreign keys of the current database for V1 schema comparison';

    public function handle(SchemaInspector $inspector): int
    {
        $snap = $inspector->snapshot();
        unset($snap['tables']['migrations']['columns']['id']['default']);
        $path = $this->option('output') ?: base_path(SchemaAudit::RELEASE_SCHEMA);
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, json_encode($snap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        $this->info(sprintf('%d tables, %d foreign keys -> %s', count($snap['tables']), count($snap['foreign_keys']), $path));
        return self::SUCCESS;
    }
}
