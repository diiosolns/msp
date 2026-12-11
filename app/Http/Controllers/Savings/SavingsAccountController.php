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
        $balances = null;
        if (in_array($record->status, ['active', 'approved'], true)) {
            // Read-only view: expired holds no longer restrict, even before the next posting marks them expired.
            $available = \App\Services\Savings\SavingsMoney::units((string) $record->ledger_balance)
                - \App\Services\Savings\SavingsBalances::holdUnits((int) $record->tenant_id, (int) $record->id);
            $balances = ['available' => $available, 'withdrawable' => \App\Services\Savings\SavingsBalances::withdrawableUnits($record, $available),
                'fee' => \App\Services\Savings\SavingsTerms::withdrawalFee($record->savingsProduct)];
        }
        return view('savings.accounts.show', ['record'=>$record, 'balances'=>$balances,
            'reconciliation'=>app(\App\Services\Savings\SavingsLedgerReconciliation::class)->check($record),
            'can'=>['decide'=>$this->scope->can('savings.accounts.approve'), 'close'=>$this->scope->can('savings.accounts.close'),
                'interest'=>$this->scope->can('savings.interest.post'), 'deposit'=>$this->scope->can('savings.deposits.create'),
                'withdraw'=>$this->scope->can('savings.withdrawals.create'), 'hold'=>$this->scope->can('savings.holds.create')],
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
        return redirect()->route('savings.accounts.show',$record->id)->with('success','Account opening recorded; it awaits approval by an independent checker.');
    }
    /** POST savings/accounts/{account}/decide: checker approves or rejects an opening. */
    public function decide(Request $request, int $account)
    {
        $data=$request->validate(['decision'=>['required','in:approved,rejected'],'note'=>['nullable','string','max:1000']]);
        $record=$this->service->decide($account,$data['decision'],$data['note'] ?? null);
        return redirect()->route('savings.accounts.show',$record->id)->with('success', match ($record->status) {
            'approved' => 'Account approved; it becomes active when the opening deposit is posted.',
            'active' => 'Account approved and active.', default => 'Account opening rejected.' });
    }
    /** POST savings/accounts/{account}/close: close an account whose balances are all zero. */
    public function close(int $account)
    {
        $this->service->close($account);
        return redirect()->route('savings.accounts.show',$account)->with('success','Account closed.');
    }
    /** POST savings/accounts/{account}/interest/capitalise: accounting maker drafts the interest journal. */
    public function capitalise(Request $request, int $account)
    {
        $data=$request->validate(['posting_date'=>['required','date_format:Y-m-d','before_or_equal:today'],'closing'=>['nullable','boolean']]);
        $journal=app(\App\Services\Savings\SavingsInterestService::class)->prepareCapitalisation($account,$data['posting_date'],(bool) ($data['closing'] ?? false));
        return redirect()->route('accounting.journals.show',$journal)->with('success','Interest capitalisation journal drafted. Submit it to an independent checker; posting credits the account.');
    }
    private function branches()
    {
        return DB::table('branch_offices')->where('tenant_id',$this->scope->tenantId())->whereIn('id',$this->scope->branchIds())->orderBy('id')->get(['id','name']);
    }
}
