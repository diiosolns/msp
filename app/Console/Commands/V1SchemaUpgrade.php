<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Database\SchemaUpgrader;
use Illuminate\Console\Command;

/** Runs (or resumes) the checkpointed V1 schema upgrade outside the migration, e.g. after findings were resolved. */
final class V1SchemaUpgrade extends Command
{
    protected $signature = 'v1:schema-upgrade {--force : Required outside local/testing}';
    protected $description = 'Apply or resume the V1 engine/index/foreign-key upgrade (idempotent, checkpointed)';

    public function handle(SchemaUpgrader $upgrader): int
    {
        if (!app()->environment(['local', 'testing']) && !$this->option('force')) {
            $this->error('Take a backup and run v1:schema-audit first, then pass --force.');
            return self::FAILURE;
        }
        $log = $upgrader->run(fn (string $step, string $status) => $this->line("{$status}: {$step}"));
        $done = count(array_filter($log, fn ($l) => $l['status'] === 'completed'));
        $skipped = array_filter($log, fn ($l) => $l['status'] === 'skipped');
        $this->info("{$done} steps completed, " . count($skipped) . ' skipped.');
        foreach ($skipped as $s) {
            $this->warn("skipped {$s['step']}: {$s['detail']}");
        }
        return self::SUCCESS;
    }
}
