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
        return view('loans.penalties.show',['record'=>$this->service->find($penalty), 'waivers'=>$this->service->waivers($penalty)]);
    }

    /** POST loans/accounts/{loan}/penalties/assess: apply the product's late-payment rule to late installments. */
    public function assess(int $loan): \Illuminate\Http\RedirectResponse
    {
        $created = $this->service->assessDue($loan);
        return back()->with('success', count($created) ? count($created) . ' penalty(ies) assessed from the product rule.' : 'No installment is due a new penalty.');
    }

    /** POST loans/penalties/{penalty}/waivers: maker requests a waiver. */
    public function requestWaiver(Request $request, int $penalty): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate(['amount'=>['required','numeric','gt:0','decimal:0,4'], 'reason'=>['required','string','min:10','max:2000']]);
        $this->service->requestWaiver($penalty, (string) $data['amount'], $data['reason']);
        return redirect()->route('loans.penalties.show', $penalty)->with('success', 'Waiver requested; another user must approve it.');
    }

    /** POST loans/penalties/waivers/{waiver}/decide: checker decides. */
    public function decideWaiver(Request $request, int $waiver): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate(['decision'=>['required','in:approved,rejected'], 'note'=>['nullable','string','max:2000']]);
        $row = $this->service->decideWaiver($waiver, $data['decision'], $data['note'] ?? null);
        return redirect()->route('loans.penalties.show', $row->penalty_id)->with('success', 'Waiver ' . $data['decision'] . '.');
    }
}
