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
        if ($request->filled('type')) { $request->validate(['type'=>['nullable',Rule::in(['deposit','withdrawal','fee','interest_credit','reversal','opening_balance'])]]); $q->where('transaction_type',$request->input('type')); }
        $this->dates($q,$f,'value_date');
        return view('savings.transactions.index',['records'=>$q->orderByDesc('id')->paginate($this->pageSize($f))->withQueryString()]);
    }
    public function show(int $transaction)
    {
        $this->scope->authorize('savings.transactions.view');
        return view('savings.transactions.show',['record'=>$this->scope->related(SavingsTransaction::class)->with(['savingsAccount','initiatedBy','approvedBy'])->findOrFail($transaction),
            'canApprove'=>$this->scope->can('savings.transactions.approve'), 'canCancel'=>$this->scope->can('savings.transactions.cancel'),
            'canReverse'=>$this->scope->can('savings.transactions.reverse'), 'canSettle'=>$this->scope->can('payments.settlements.create')]);
    }
    public function approve(int $transaction)
    {
        $this->service->approve($transaction);
        return back()->with('success','Transaction approved. Posting awaits verified payment and journal evidence.');
    }
    /**
     * POST savings/transactions/{transaction}/reverse. Step 1 drafts the compensating journal (maker); step 2 is an
     * independent accounting checker posting it, which applies the reversal. If the poster could not apply it,
     * pressing Reverse again applies the posted reversal.
     */
    public function reverse(Request $request, int $transaction)
    {
        $this->scope->authorize('savings.transactions.reverse');
        $tx=$this->scope->related(SavingsTransaction::class)->findOrFail($transaction);
        if ($tx->status==='reversed') {
            return redirect()->route('savings.transactions.show',$tx->id)->with('success','This transaction is already reversed.');
        }
        $journal=$tx->journal_entry_id ? \Illuminate\Support\Facades\DB::table('acc_journal_entries')->where('tenant_id',$this->scope->tenantId())->where('id',$tx->journal_entry_id)->first() : null;
        if ($journal && $journal->reversed_by_id) {
            $this->service->reverseConfirmed($tx->id,(int) $journal->reversed_by_id,'Reversal journal posted in Accounting');
            return redirect()->route('savings.transactions.show',$tx->id)->with('success','Posted reversal applied to the account.');
        }
        if ($journal && \Illuminate\Support\Facades\DB::table('acc_journal_entries')->where('tenant_id',$this->scope->tenantId())->where('source_type','reversal_draft')->where('source_id',$journal->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['reason'=>'A reversal journal already awaits an independent checker in Accounting.']);
        }
        $data=$request->validate(['reason'=>['required','string','min:10','max:1000']]);
        $draft=$this->service->requestReversal($tx->id,$data['reason']);
        return redirect()->route('accounting.journals.show',$draft)->with('success','Reversal journal drafted. Submit it to an independent checker; the account changes when it is posted.');
    }
    public function cancel(int $transaction)
    {
        $this->service->cancel($transaction);
        return back()->with('success','Pending instruction cancelled.');
    }
}
