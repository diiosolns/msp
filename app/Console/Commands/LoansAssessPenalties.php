<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Loans\LoanCollectionsAccess;
use App\Services\Loans\LoanDelinquency;
use App\Services\Loans\LoanPenaltyService;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class LoansAssessPenalties extends ScheduledTenantCommand
{
    protected $signature = 'loans:assess-penalties {--tenant= : Only this institution id} {--as-of= : Assessment date (default today)}';
    protected $description = 'Assess late-payment penalties under each product rule for institutions that enabled it';

    protected function task(): string { return 'loan_penalties'; }

    protected function work(int $tenantId): array
    {
        $scope = app(LoanCollectionsAccess::class);
        $scope->authorize('loans.penalties.assess');
        $service = app(LoanPenaltyService::class);
        $out = ['loans' => 0, 'penalties' => 0, 'skipped' => []];
        foreach ($scope->loans()->whereIn('status', LoanDelinquency::OPEN)->orderBy('id')->pluck('id') as $loanId) {
            try {
                $r = $service->assessDue((int) $loanId, $this->option('as-of') ?: null);
                $out['loans']++;
                $out['penalties'] += count($r);
            } catch (ValidationException $e) {
                $out['skipped'][(int) $loanId] = implode(' ', collect($e->errors())->flatten()->all());
            } catch (HttpException $e) {
                if ($e->getStatusCode() === 403) {
                    throw $e;
                }
                $out['skipped'][(int) $loanId] = $e->getMessage();
            }
        }
        return $out;
    }
}
