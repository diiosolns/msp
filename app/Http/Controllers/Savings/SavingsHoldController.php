<?php
namespace App\Http\Controllers\Savings;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Savings\Concerns\SavingsFilters;
use App\Models\Savings\SavingsHold;
use App\Services\Savings\{SavingsAccess,SavingsHoldService};
use Illuminate\Http\Request;

final class SavingsHoldController extends Controller
{
    use SavingsFilters;
    public function __construct(private readonly SavingsAccess $scope, private readonly SavingsHoldService $service) {}
    public function index(Request $request)
    {
        $this->scope->authorize('savings.holds.view'); $f=$this->filters($request,true);
        $q=$this->scope->related(SavingsHold::class)->with('savingsAccount');
        if (!empty($f['search'])) $q->where(fn ($q) => $q->where('reason','like','%'.$f['search'].'%')
            ->orWhereHas('savingsAccount',fn ($a) => $a->where('account_number','like','%'.$f['search'].'%')));
        if (!empty($f['status'])) $q->where('status',$f['status']);
        $this->dates($q,$f,'placed_at');
        return view('savings.holds.index',['records'=>$q->orderByDesc('placed_at')->paginate($this->pageSize($f))->withQueryString(),
            'canManage'=>$this->scope->can('savings.holds.create')]);
    }
    public function show(int $hold)
    {
        $this->scope->authorize('savings.holds.view');
        return view('savings.holds.show',['record'=>$this->scope->related(SavingsHold::class)->with('savingsAccount')->findOrFail($hold),
            'canManage'=>$this->scope->can('savings.holds.release')]);
    }
    public function create()
    {
        $this->scope->authorize('savings.holds.create');
        return view('savings.holds.create',['accounts'=>$this->scope->accounts()->where('status','active')->orderBy('account_number')->limit(500)->get(),
            'selected'=>(int) request()->query('account_id')]);
    }
    public function store(Request $request)
    {
        $this->scope->authorize('savings.holds.create');
        $data=$request->validate(['savings_account_id'=>['required','integer'], 'reason'=>['required','string','max:1000'],
            'amount'=>['required','numeric','gt:0','decimal:0,4'], 'expires_at'=>['nullable','date','after:now']]);
        $hold=$this->service->place((int)$data['savings_account_id'],$data);
        return redirect()->route('savings.holds.show',$hold->id)->with('success','Funds placed on hold.');
    }
    public function release(Request $request, int $hold)
    {
        $data=$request->validate(['note'=>['nullable','string','max:1000']]);
        $this->service->release($hold, $data['note'] ?? null);
        return back()->with('success','Hold released.');
    }
}
