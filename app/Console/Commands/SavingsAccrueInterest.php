<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Savings\SavingsInterestService;

final class SavingsAccrueInterest extends ScheduledTenantCommand
{
    protected $signature = 'savings:accrue-interest {--tenant= : Only this institution id} {--through= : Last day to accrue (default yesterday)}';
    protected $description = 'Accrue daily savings interest (memo) for institutions that enabled it';

    protected function task(): string { return 'savings_accrual'; }

    protected function work(int $tenantId): array
    {
        $through = $this->option('through') ?: now()->subDay()->toDateString();
        return app(SavingsInterestService::class)->accrueAll($through) + ['through' => $through];
    }
}
