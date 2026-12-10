<?php
namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Services\Loans\LoanPenaltyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class LoanPenaltyController extends Controller
{
    public function __construct(private readonly LoanPenaltyService $service) {}
    public function index(Request $request): View
    {
        $filters = $request->validate(['per_page'=>['nullable','integer','in:10,20,50,100'], 'search'=>['nullable','string','max:120'], 'status'=>['nullable','string','max:50']]);
        $query = $this->service->query()->with(['loan.client']);
        if (filled($filters['search'] ?? null)) {
            $s = trim($filters['search']);
            $query->where(fn ($q) => $q->where('rule_code','like',"%{$s}%")
                ->orWhereHas('loan',fn ($l) => $l->where('loan_number','like',"%{$s}%")));
        }
        if (filled($filters['status'] ?? null)) $query->where('status',$filters['status']);
        return view('loans.penalties.index', ['records'=>$query->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString()]);
    }
    public function show(int $penalty): View
    {
        return view('loans.penalties.show',['record'=>$this->service->find($penalty)]);
    }
}
