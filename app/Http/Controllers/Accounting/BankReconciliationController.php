<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Accounting\AccBankAccount;
use App\Services\Accounting\{BankReconciliationService,BankingAccess,BankingDateFilter};
use Illuminate\Http\Request;

class BankReconciliationController extends Controller
{
    public function __construct(private readonly BankReconciliationService $service,private readonly BankingAccess $access) {}
    public function index(Request $request)
    {
        $records=$this->service->query($request)->orderByDesc('period_end')->paginate($this->access->pageSize())->withQueryString();
        $branches=$this->access->branches();$dates=BankingDateFilter::resolve($request);
        $bankAccounts=$this->access->scope(AccBankAccount::query())->orderBy('bank_name')->get(['id','account_name','bank_name']);
        return view('accounting.bank-reconciliations.index',compact('records','branches','bankAccounts','dates'));
    }
    public function show(Request $request,int $bank_reconciliation)
    {
        $record=$this->service->find($bank_reconciliation);
        $lines=$this->service->lines($record,$request);
        return view('accounting.bank-reconciliations.show',compact('record','lines'));
    }
}
