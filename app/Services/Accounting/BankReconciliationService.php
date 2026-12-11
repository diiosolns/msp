<?php
namespace App\Services\Accounting;

use App\Models\Accounting\AccBankReconciliation;
use Illuminate\Http\Request;

final class BankReconciliationService
{
    public function __construct(private readonly BankingAccess $access) {}
    public function query(Request $request)
    {
        $this->access->view('accounting.bank_reconciliations.view');
        $q=AccBankReconciliation::query()->where('tenant_id',$this->access->tenantId())
            ->whereHas('bankAccount',fn($b)=>$b->where('tenant_id',$this->access->tenantId())
                ->whereIn('branch_id',$this->access->branchIds()))
            ->with(['bankAccount:id,account_name,bank_name,branch_id,currency_code']);
        if($request->filled('q')){ $term=trim((string)$request->query('q'));
            $q->whereHas('bankAccount',fn($b)=>$b->where('bank_name','like',"%{$term}%")
                ->orWhere('account_name','like',"%{$term}%")); }
        if($request->filled('status')) $q->where('status',$request->query('status'));
        if($request->filled('bank_account_id')) $q->where('bank_account_id',(int)$request->query('bank_account_id'));
        if($request->filled('branch_id')) $q->whereHas('bankAccount',fn($b)=>$b->where('branch_id',(int)$request->query('branch_id')));
        return BankingDateFilter::overlap($q,'period_start','period_end',BankingDateFilter::resolve($request));
    }
    public function find(int $id): AccBankReconciliation
    {
        $this->access->view('accounting.bank_reconciliations.view');
        return AccBankReconciliation::query()->where('tenant_id',$this->access->tenantId())
            ->whereHas('bankAccount',fn($b)=>$b->where('tenant_id',$this->access->tenantId())
                ->whereIn('branch_id',$this->access->branchIds()))
            ->with(['bankAccount.branch','preparedBy','approvedBy'])->findOrFail($id);
    }
    public function lines(AccBankReconciliation $reconciliation,Request $request)
    {
        $dates=BankingDateFilter::resolve($request);
        $q=$reconciliation->accBankStatementLines()->where('tenant_id',$this->access->tenantId())
            ->with(['matchedJournalLine:id,journal_entry_id,account_id,debit,credit']);
        if($request->filled('line_status')) $q->where('match_status',$request->query('line_status'));
        if($request->filled('line_q')){ $term=trim((string)$request->query('line_q'));
            $q->where(fn($x)=>$x->where('reference','like',"%{$term}%")->orWhere('description','like',"%{$term}%")); }
        return BankingDateFilter::apply($q,'transaction_date',$dates)->orderByDesc('transaction_date')->paginate($this->access->pageSize())->withQueryString();
    }
}
