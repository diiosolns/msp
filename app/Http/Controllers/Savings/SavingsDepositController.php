<?php
namespace App\Http\Controllers\Savings;

use App\Http\Controllers\Controller;
use App\Services\Savings\{SavingsAccess,SavingsTransactionService};
use Illuminate\Http\Request;

final class SavingsDepositController extends Controller
{
    public function __construct(private readonly SavingsAccess $scope, private readonly SavingsTransactionService $service) {}
    public function create(Request $request)
    {
        $this->scope->authorize('savings.deposits.create');
        return view('savings.transactions.create', ['type'=>'deposit', 'accounts'=>$this->scope->accounts()->whereIn('status',['active','approved'])->orderBy('account_number')->limit(500)->get(),
            'selected'=>(int) $request->query('account_id')]);
    }
    public function store(Request $request)
    {
        $this->scope->authorize('savings.deposits.create');
        $data=$request->validate(['savings_account_id'=>['required','integer'],
            'amount'=>['required','numeric','gt:0','decimal:0,4'], 'value_date'=>['required','date_format:Y-m-d']]);
        $tx=$this->service->initiate((int) $data['savings_account_id'],'deposit',$data);
        return redirect()->route('savings.transactions.show',$tx->id)->with('success','Deposit instruction created; awaiting approval and verified settlement.');
    }
}
