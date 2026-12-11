<?php
namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Services\Loans\LoanRecoveryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class LoanRecoveryController extends Controller
{
    public function __construct(private readonly LoanRecoveryService $service) {}
    public function index(Request $request): View
    {
        $filters = $request->validate(['per_page'=>['nullable','integer','in:10,20,50,100'], 'search'=>['nullable','string','max:120']]);
        $query = $this->service->query()->with(['loan.client','writeOff']);
        if (filled($filters['search'] ?? null)) {
            $s = trim($filters['search']);
            $query->whereHas('loan',fn ($q) => $q->where('loan_number','like',"%{$s}%"));
        }
        return view('loans.recoveries.index',['records'=>$query->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString()]);
    }
    public function show(int $recovery): View
    {
        return view('loans.recoveries.show',['record'=>$this->service->find($recovery)]);
    }

    public function create(): View
    {
        return view('loans.recoveries.create', ['writeOffs' => $this->service->recoverable()]);
    }

    /** POST loans/recoveries: records an expected receipt; it is settled through Payments > Settlements. */
    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate(['write_off_id'=>['required','integer'], 'amount'=>['required','numeric','gt:0','decimal:0,4']]);
        $record = $this->service->request((int) $data['write_off_id'], (string) $data['amount']);
        return redirect()->route('loans.recoveries.show', $record->id)
            ->with('success', 'Recovery recorded as pending. Open its settlement to record the receipt evidence.');
    }
}
