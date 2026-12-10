<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\{BankAccountService,BankingAccess,BankingDateFilter};
use Illuminate\Http\Request;

class BankAccountController extends Controller
{
    public function __construct(private readonly BankAccountService $service,private readonly BankingAccess $access) {}
    public function index(Request $request)
    {
        $records=$this->service->query($request)->latest('id')->paginate($this->access->pageSize())->withQueryString();
        $branches=$this->access->branches();$dates=BankingDateFilter::resolve($request);
        return view('accounting.bank-accounts.index',compact('records','branches','dates'));
    }
    public function show(int $bank_account)
    {
        $record=$this->service->find($bank_account);
        $reconciliations=$record->accBankReconciliations()->where('tenant_id',$this->access->tenantId())
            ->orderByDesc('period_end')->limit(10)->get();
        return view('accounting.bank-accounts.show',compact('record','reconciliations'));
    }
}
