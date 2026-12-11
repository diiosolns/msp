<?php
namespace App\Http\Controllers\Savings;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Savings\Concerns\SavingsFilters;
use App\Models\Savings\SavingsProduct;
use App\Services\Savings\{SavingsAccess, SavingsAccountService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SavingsAccountController extends Controller
{
    use SavingsFilters;
    public function __construct(private readonly SavingsAccess $scope, private readonly SavingsAccountService $service) {}
    public function index(Request $request)
    {
        $this->scope->authorize('savings.accounts.view'); $f=$this->filters($request, true);
        $q=$this->scope->accounts()->with(['client','savingsProduct']);
        if (!empty($f['search'])) $q->where(fn ($q) => $q->where('account_number','like','%'.$f['search'].'%')
            ->orWhereHas('client', fn ($c) => $c->where('client_number','like','%'.$f['search'].'%')));
        if (!empty($f['status'])) $q->where('status',$f['status']);
        if (!empty($f['branch_id'])) $q->where('branch_id',$f['branch_id']);
        $this->dates($q,$f,'opened_at');
        return view('savings.accounts.index', ['records'=>$q->orderByDesc('opened_at')->paginate($this->pageSize($f))->withQueryString(),
            'canCreate'=>$this->scope->can('savings.accounts.create'), 'branches'=>$this->branches()]);
    }
    public function show(int $account)
    {
        $record=$this->scope->account($account, 'savings.accounts.view')->load(['client','savingsProduct','branch']);
        return view('savings.accounts.show', ['record'=>$record,
            'transactions'=>$record->savingsTransactions()->orderByDesc('id')->limit(20)->get(),
            'holds'=>$record->savingsHolds()->orderByDesc('id')->limit(20)->get(),
            'interest'=>$record->savingsInterestAccruals()->orderByDesc('accrual_date')->limit(20)->get()]);
    }
    public function create()
    {
        $this->scope->authorize('savings.accounts.create');
        return view('savings.accounts.create', ['branches'=>$this->branches(),
            'products'=>SavingsProduct::query()->where('tenant_id',$this->scope->tenantId())->where('status','active')->orderBy('name')->get(),
            'clients'=>DB::table('client_profiles')->where('tenant_id',$this->scope->tenantId())
                ->whereIn('branch_id',$this->scope->branchIds())->orderByDesc('id')->limit(500)->get(['id','branch_id','client_number'])]);
    }
    public function store(Request $request)
    {
        $this->scope->authorize('savings.accounts.create');
        $data=$request->validate(['branch_id'=>['required','integer'],'client_id'=>['required','integer'],
            'savings_product_id'=>['required','integer']]);
        $record=$this->service->open($data);
        return redirect()->route('savings.accounts.show',$record->id)->with('success','Account opened with zero balances. Post a confirmed deposit separately.');
    }
    private function branches()
    {
        return DB::table('branch_offices')->where('tenant_id',$this->scope->tenantId())->whereIn('id',$this->scope->branchIds())->orderBy('id')->get(['id','name']);
    }
}
