<?php
namespace App\Services\Accounting;

use App\Models\Accounting\AccBankAccount;
use Illuminate\Http\Request;

final class BankAccountService
{
    public function __construct(private readonly BankingAccess $access) {}
    public function query(Request $request)
    {
        $this->access->view('accounting.bank_accounts.view');
        $q=$this->access->scope(AccBankAccount::query())->with(['branch:id,name','glAccount:id,account_code,account_name']);
        if($request->filled('q')){
            $term=trim((string)$request->query('q'));
            $q->where(fn($x)=>$x->where('account_name','like',"%{$term}%")
                ->orWhere('bank_name','like',"%{$term}%"));
        }
        if($request->filled('status')) $q->where('status',$request->query('status'));
        if($request->filled('branch_id')) $q->where('branch_id',(int)$request->query('branch_id'));
        return BankingDateFilter::apply($q,'created_at',BankingDateFilter::resolve($request));
    }
    public function find(int $id): AccBankAccount
    { $this->access->view('accounting.bank_accounts.view');return $this->access->scope(AccBankAccount::query())->with(['branch','glAccount'])->findOrFail($id); }
}
