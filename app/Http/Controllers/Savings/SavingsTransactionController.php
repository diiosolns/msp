<?php
namespace App\Http\Controllers\Savings;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Savings\Concerns\SavingsFilters;
use App\Models\Savings\SavingsTransaction;
use App\Services\Savings\{SavingsAccess, SavingsTransactionService};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SavingsTransactionController extends Controller
{
    use SavingsFilters;
    public function __construct(private readonly SavingsAccess $scope, private readonly SavingsTransactionService $service) {}
    public function index(Request $request)
    {
        $this->scope->authorize('savings.transactions.view'); $f=$this->filters($request,true);
        $q=$this->scope->related(SavingsTransaction::class)->with('savingsAccount');
        if (!empty($f['search'])) $q->where(fn ($q) => $q->where('transaction_number','like','%'.$f['search'].'%')
            ->orWhereHas('savingsAccount',fn ($a) => $a->where('account_number','like','%'.$f['search'].'%')));
        if (!empty($f['status'])) $q->where('status',$f['status']);
        if (!empty($f['branch_id'])) $q->where('branch_id',$f['branch_id']);
        if ($request->filled('type')) { $request->validate(['type'=>['nullable',Rule::in(['deposit','withdrawal','interest_credit','reversal'])]]); $q->where('transaction_type',$request->input('type')); }
        $this->dates($q,$f,'value_date');
        return view('savings.transactions.index',['records'=>$q->orderByDesc('id')->paginate($this->pageSize($f))->withQueryString()]);
    }
    public function show(int $transaction)
    {
        $this->scope->authorize('savings.transactions.view');
        return view('savings.transactions.show',['record'=>$this->scope->related(SavingsTransaction::class)->with(['savingsAccount','initiatedBy','approvedBy'])->findOrFail($transaction),
            'canApprove'=>$this->scope->can('savings.transactions.approve'), 'canCancel'=>$this->scope->can('savings.transactions.cancel')]);
    }
    public function approve(int $transaction)
    {
        $this->service->approve($transaction);
        return back()->with('success','Transaction approved. Posting awaits verified payment and journal evidence.');
    }
    public function cancel(int $transaction)
    {
        $this->service->cancel($transaction);
        return back()->with('success','Pending instruction cancelled.');
    }
}
