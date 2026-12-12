<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Loans\LoanOverdueService;

final class LoansRefreshOverdue extends ScheduledTenantCommand
{
    protected $signature = 'loans:refresh-overdue {--tenant= : Only this institution id}';
    protected $description = 'Refresh days past due and delinquency status for institutions that enabled it (runs as their configured staff member)';

    protected function task(): string { return 'loans_overdue'; }

    protected function work(int $tenantId): array
    {
        return ['changed' => app(LoanOverdueService::class)->refreshAll()];
    }
}
