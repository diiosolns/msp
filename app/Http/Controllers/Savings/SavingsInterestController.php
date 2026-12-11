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
    public function show(int $interest)
    {
        $this->scope->authorize('savings.interest.view');
        return view('savings.interest.show',['record'=>$this->scope->related(SavingsInterestAccrual::class)->with('savingsAccount')->findOrFail($interest)]);
    }
}
