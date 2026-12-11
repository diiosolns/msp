<?php
namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Services\Loans\LoanOverdueService;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

final class LoanOverdueController extends Controller
{
    public function __construct(private readonly LoanOverdueService $service) {}
    public function index(Request $request): View
    {
        $filters = $request->validate(['per_page' => ['nullable','integer','in:10,20,50,100'], 'search' => ['nullable','string','max:120'], 'min_days' => ['nullable','integer','min:0','max:36500']]);
        $query = $this->service->query()->with(['client', 'branch']);
        if (filled($filters['search'] ?? null)) {
            $search = trim($filters['search']);
            $query->where(fn ($q) => $q->where('loan_number','like',"%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('client_number','like',"%{$search}%")));
        }
        if (filled($filters['min_days'] ?? null)) $query->where('days_past_due', '>=', (int) $filters['min_days']);
        return view('loans.overdue.index', [
            'records' => $query->orderByDesc('days_past_due')->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString(),
            'total' => (clone $query)->count(),
        ]);
    }
    public function show(int $id): View
    {
        return view('loans.overdue.show', ['record' => $this->service->find($id)]);
    }

    /** POST loans/overdue/refresh: recompute days past due for every open loan in the user's branches. */
    public function refreshAll(): \Illuminate\Http\RedirectResponse
    {
        $changed = $this->service->refreshAll();
        return redirect()->route('loans.overdue.index')->with('success', "Days past due recomputed from the schedules; {$changed} loan(s) changed.");
    }

    /** POST loans/overdue/{id}/refresh */
    public function refresh(int $id): \Illuminate\Http\RedirectResponse
    {
        $loan = $this->service->refreshDaysPastDue($id);
        return back()->with('success', "Days past due: {$loan->days_past_due}; status {$loan->status}.");
    }
}
