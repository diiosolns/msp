<?php
namespace App\Services\Reports;
use App\Models\Loans\LoanAccount;
use App\Services\Support\BaseService;
class PortfolioReportService extends BaseService {
    public function summary(): array {
        $q=LoanAccount::query();
        return [
            'active_loans'=>(clone $q)->whereIn('status',['active','overdue'])->count(),
            'principal_outstanding'=>(float)(clone $q)->sum('principal_outstanding'),
            'interest_outstanding'=>(float)(clone $q)->sum('interest_outstanding'),
            'par30_balance'=>(float)(clone $q)->where('days_past_due','>=',30)->sum('principal_outstanding'),
            'par90_balance'=>(float)(clone $q)->where('days_past_due','>=',90)->sum('principal_outstanding'),
        ];
    }
}
