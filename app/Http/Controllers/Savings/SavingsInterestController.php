<?php
namespace App\Http\Controllers\Savings;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Savings\Concerns\SavingsFilters;
use App\Models\Savings\SavingsInterestAccrual;
use App\Services\Savings\SavingsAccess;
use Illuminate\Http\Request;

final class SavingsInterestController extends Controller
{
    use SavingsFilters;
    public function __construct(private readonly SavingsAccess $scope) {}
    public function index(Request $request)
    {
        $this->scope->authorize('savings.interest.view'); $f=$this->filters($request,true);
        $q=$this->scope->related(SavingsInterestAccrual::class)->with('savingsAccount');
        if (!empty($f['search'])) $q->whereHas('savingsAccount',fn ($a) => $a->where('account_number','like','%'.$f['search'].'%'));
        if ($request->filled('posted')) { $request->validate(['posted'=>['in:0,1']]); $q->where('posted',$request->input('posted')); }
        $this->dates($q,$f,'accrual_date');
        return view('savings.interest.index',['records'=>$q->orderByDesc('accrual_date')->orderByDesc('id')->paginate($this->pageSize($f))->withQueryString()]);
    }
    /** POST savings/interest/accrue: accrue daily interest for one account or all accessible active accounts. */
    public function accrue(Request $request)
    {
        $data=$request->validate(['through_date'=>['required','date_format:Y-m-d','before_or_equal:today'],'account_id'=>['nullable','integer']]);
        $service=app(\App\Services\Savings\SavingsInterestService::class);
        if (!empty($data['account_id'])) {
            $r=$service->accrue((int) $data['account_id'],$data['through_date']);
            return back()->with('success',"{$r['created']} daily accrual(s) recorded, {$r['amount']} in total, through {$r['through']}.");
        }
        $r=$service->accrueAll($data['through_date']);
        $skipped=count($r['skipped']);
        return back()->with('success',"{$r['created']} daily accrual(s) recorded on {$r['accounts']} account(s)".($skipped ? "; {$skipped} account(s) skipped (unsupported product terms)." : '.'));
    }
    public function show(int $interest)
    {
        $this->scope->authorize('savings.interest.view');
        return view('savings.interest.show',['record'=>$this->scope->related(SavingsInterestAccrual::class)->with('savingsAccount')->findOrFail($interest)]);
    }
}
