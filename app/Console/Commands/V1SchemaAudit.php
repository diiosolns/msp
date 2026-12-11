<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Database\SchemaAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Read-only audit of schema and data against the release schema. Writes a JSON report for review. */
final class V1SchemaAudit extends Command
{
    protected $signature = 'v1:schema-audit {--output= : JSON report path} {--no-data : Schema checks only} {--persist : Also store findings in sys_db_upgrade_findings}';
    protected $description = 'Audit engines, indexes, foreign keys, orphans, cross-tenant parents, duplicates and ledger drift before upgrading';

    public function handle(SchemaAudit $audit): int
    {
        $findings = $audit->run(null, !$this->option('no-data'));
        $runId = (string) Str::uuid();
        $path = $this->option('output') ?: storage_path('app/private/v1-upgrade/audit-' . now()->format('Ymd-His') . '.json');
        @mkdir(dirname($path), 0770, true);
        file_put_contents($path, json_encode(['run_id' => $runId, 'database' => config('database.connections.' . config('database.default') . '.database'),
            'generated_at' => now()->toIso8601String(), 'findings' => $findings], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        if ($this->option('persist')) {
            $audit->persist($findings, $runId);
        }
        $summary = [];
        foreach ($findings as $f) {
            $summary[$f['severity'] . ' ' . $f['check']] = ($summary[$f['severity'] . ' ' . $f['check']] ?? 0) + 1;
        }
        ksort($summary);
        $this->table(['severity check', 'findings'], array_map(fn ($k, $v) => [$k, $v], array_keys($summary), $summary));
        $this->line("Report: {$path}");
        return self::SUCCESS;
    }
}
