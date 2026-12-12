<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Scheduling\TenantTaskRunner;
use Illuminate\Console\Command;

/** Shared output for the institution-scoped scheduled tasks (see TenantTaskRunner). */
abstract class ScheduledTenantCommand extends Command
{
    abstract protected function task(): string;

    abstract protected function work(int $tenantId): array;

    public function handle(TenantTaskRunner $runner): int
    {
        $tenant = $this->option('tenant');
        $results = $runner->run($this->task(), fn (int $tenantId) => $this->work($tenantId), $tenant !== null ? (int) $tenant : null);
        if ($results === []) {
            $this->info('No institution has enabled this task (setting scheduler.' . $this->task() . ').');
        }
        foreach ($results as $r) {
            $line = sprintf('Institution %d: %s%s%s', $r['tenant_id'], $r['status'],
                $r['message'] ? ' — ' . $r['message'] : '', $r['summary'] ? ' ' . json_encode($r['summary']) : '');
            $r['status'] === 'failed' ? $this->error($line) : $this->line($line);
        }
        // A failure of one institution never stops the others; the exit code reports it to cron/monitoring.
        return collect($results)->contains(fn ($r) => $r['status'] === 'failed') ? self::FAILURE : self::SUCCESS;
    }
}
