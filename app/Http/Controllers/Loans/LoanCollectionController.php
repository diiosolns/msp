<?php
namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Services\Loans\{LoanCollectionService, LoanCollectionsAccess};
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class LoanCollectionController extends Controller
{
    public function __construct(private readonly LoanCollectionService $service, private readonly LoanCollectionsAccess $scope) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['per_page'=>['nullable','integer',Rule::in([10,20,50,100])], 'search'=>['nullable','string','max:120'], 'case_status'=>['nullable','string','max:40'], 'priority'=>['nullable','string','max:30']]);
        $query = $this->service->query()->with(['loan.client', 'assignedTo']);
        if (filled($filters['search'] ?? null)) {
            $s = trim($filters['search']);
            $query->whereHas('loan', fn ($q) => $q->where('loan_number','like',"%{$s}%"));
        }
        if (filled($filters['case_status'] ?? null)) $query->where('case_status', $filters['case_status']);
        if (filled($filters['priority'] ?? null)) $query->where('priority', $filters['priority']);
        return view('loans.collections.index', ['records'=>$query->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString()]);
    }
    public function show(int $collection): View
    {
        return view('loans.collections.show', ['record'=>$this->service->find($collection)]);
    }
    public function create(): View
    {
        $this->scope->authorize('loans.collections.create');
        return view('loans.collections.create', [
            'loans' => $this->scope->loans()->whereIn('status', ['active','overdue','in_arrears','written_off'])
                ->orderByDesc('id')->limit(500)->get(['id','loan_number','currency_code','days_past_due']),
            'officers' => DB::table('tenant_users as tu')->join('sys_users as u','u.id','=','tu.user_id')
                ->where('tu.tenant_id',$this->scope->tenantId())->where('tu.status','active')
                ->orderBy('u.id')->get(['u.id','u.email']),
        ]);
    }
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'loan_id'=>['required','integer'], 'assigned_to'=>['nullable','integer'],
            'priority'=>['required',Rule::in(['low','medium','high','critical'])],
            'next_action_at'=>['nullable','date'],
        ]);
        $case = $this->service->open($data);
        return redirect()->route('loans.collections.show',$case->id)->with('success','Collection case opened.');
    }
    public function addAction(Request $request, int $collection): RedirectResponse
    {
        $data = $request->validate([
            'action_type'=>['required',Rule::in(['call','sms','email','visit','letter','promise_to_pay','other'])],
            'notes'=>['nullable','string','max:5000'],
            'promise_to_pay_amount'=>['required_if:action_type,promise_to_pay','nullable','numeric','gt:0','decimal:0,4'],
            'promise_to_pay_date'=>['required_if:action_type,promise_to_pay','nullable','date','after_or_equal:today'],
            'next_follow_up_at'=>['nullable','date'],
        ]);
        $this->service->addAction($collection, $data);
        return redirect()->route('loans.collections.show',$collection)->with('success','Collection action recorded.');
    }
    public function close(int $collection): RedirectResponse
    {
        $this->service->close($collection);
        return redirect()->route('loans.collections.show',$collection)->with('success','Collection case closed.');
    }
}
