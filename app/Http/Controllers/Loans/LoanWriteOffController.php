<?php
namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Services\Loans\{LoanWriteOffService, LoanCollectionsAccess};
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LoanWriteOffController extends Controller
{
    public function __construct(private readonly LoanWriteOffService $service, private readonly LoanCollectionsAccess $scope) {}
    public function index(Request $request): View
    {
        $filters = $request->validate(['per_page'=>['nullable','integer',Rule::in([10,20,50,100])], 'search'=>['nullable','string','max:120'], 'status'=>['nullable','string','max:40']]);
        $query = $this->service->query()->with(['loan.client','requestedBy']);
        if (filled($filters['search'] ?? null)) {
            $s = trim($filters['search']);
            $query->whereHas('loan',fn ($q) => $q->where('loan_number','like',"%{$s}%"));
        }
        if (filled($filters['status'] ?? null)) $query->where('status',$filters['status']);
        return view('loans.write-offs.index',['records'=>$query->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString()]);
    }
    public function show(int $write_off): View
    {
        return view('loans.write-offs.show',['record'=>$this->service->find($write_off)]);
    }
    public function create(): View
    {
        $this->scope->authorize('loans.write_offs.create');
        return view('loans.write-offs.create',[
            'loans'=>$this->scope->loans()->whereIn('status',['active','overdue','in_arrears'])
                ->orderByDesc('id')->limit(500)->get(),
        ]);
    }
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['loan_id'=>['required','integer'], 'reason'=>['required','string','min:10','max:5000']]);
        $record = $this->service->request((int) $data['loan_id'], $data['reason']);
        return redirect()->route('loans.write-offs.show',$record->id)->with('success','Write-off request submitted.');
    }
    public function decide(Request $request, int $write_off): RedirectResponse
    {
        $data = $request->validate(['decision'=>['required',Rule::in(['approved','rejected'])]]);
        $this->service->decide($write_off, $data['decision']);
        return redirect()->route('loans.write-offs.show',$write_off)->with('success','Decision recorded; accounting posting is a separate step.');
    }
}
