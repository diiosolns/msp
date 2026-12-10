<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanAppraisal;
use App\Services\Loans\LoanAppraisalService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LoanAppraisalController extends Controller
{
    private const RECOMMENDATIONS = [
        'recommend_approval' => 'Recommend approval',
        'recommend_rejection' => 'Recommend rejection',
        'needs_more_information' => 'Needs more information',
    ];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanAppraisalService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.view');
        $query = LoanAppraisal::query()->where('tenant_id', $this->access->id())
            ->whereHas('application', fn ($q) => $q->whereIn('branch_id', $this->accessibleBranchIds()))
            ->with(['application.client', 'application.loanProduct', 'application.branch', 'officer']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->whereHas('application', fn ($q) => $q->where('application_number', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('client_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")));
        }
        if ($request->filled('recommendation') && array_key_exists((string) $request->input('recommendation'), self::RECOMMENDATIONS)) {
            $query->where('recommendation', $request->input('recommendation'));
        }
        if ($request->filled('branch_id')) {
            $branchId = (int) $request->input('branch_id');
            abort_unless(in_array($branchId, $this->accessibleBranchIds(), true), 403);
            $query->whereHas('application', fn ($q) => $q->where('branch_id', $branchId));
        }
        return view('loans.appraisals.index', [
            'records' => $query->latest('id')->paginate(20)->withQueryString(),
            'branches' => $this->branches(),
            'recommendations' => self::RECOMMENDATIONS,
        ]);
    }

    public function show(int $id): View
    {
        $this->access->manage('loans.view');
        $record = $this->findAccessible($id)->load([
            'application.client', 'application.branch', 'application.loanProduct', 'officer',
        ]);
        return view('loans.appraisals.show', compact('record'));
    }

    /** Requires adding create/store/edit/update routes; see README. */
    public function create(Request $request): View
    {
        $this->access->manage('loans.update');
        $eligible = $this->eligibleApplications();
        $selectedApplicationId = (int) $request->query('application_id', 0);
        return view('loans.appraisals.create', [
            'applications' => $eligible,
            'selectedApplicationId' => $selectedApplicationId,
            'recommendations' => self::RECOMMENDATIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('loans.update');
        $record = $this->service->create($this->validatedInput($request, true));
        return redirect()->route('loans.appraisals.show', $record->id)
            ->with('success', 'Loan appraisal recorded successfully.');
    }

    public function edit(int $id): View
    {
        $this->access->manage('loans.update');
        $record = $this->findAccessible($id)->load(['application.client', 'application.loanProduct']);
        abort_unless((int) $record->officer_id === (int) auth()->id(), 403);
        abort_unless(in_array($record->application->status, ['submitted', 'under_review'], true)
            && !$record->application->loanApprovals()->exists(), 403, 'This appraisal is locked.');
        return view('loans.appraisals.edit', ['record' => $record, 'recommendations' => self::RECOMMENDATIONS]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('loans.update');
        $record = $this->findAccessible($id);
        $record = $this->service->update($record, $this->validatedInput($request, false));
        return redirect()->route('loans.appraisals.show', $record->id)
            ->with('success', 'Loan appraisal updated successfully.');
    }

    private function validatedInput(Request $request, bool $creating): array
    {
        $rules = [
            'income' => ['required', 'numeric', 'min:0', 'max:9999999999999999'],
            'expenses' => ['required', 'numeric', 'min:0', 'max:9999999999999999'],
            'existing_debt' => ['required', 'numeric', 'min:0', 'max:9999999999999999'],
            'recommended_amount' => ['required', 'numeric', 'min:0', 'max:9999999999999999'],
            'recommendation' => ['required', Rule::in(array_keys(self::RECOMMENDATIONS))],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
        if ($creating) {
            $rules['application_id'] = ['required', 'integer', Rule::exists('loan_applications', 'id')
                ->where('tenant_id', $this->access->id())];
        }
        return $request->validate($rules);
    }

    private function findAccessible(int $id): LoanAppraisal
    {
        return LoanAppraisal::query()->where('tenant_id', $this->access->id())
            ->whereHas('application', fn ($q) => $q->whereIn('branch_id', $this->accessibleBranchIds()))
            ->findOrFail($id);
    }

    private function eligibleApplications()
    {
        return LoanApplication::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->accessibleBranchIds())
            ->whereIn('status', ['submitted', 'under_review'])
            ->whereDoesntHave('loanAppraisals')
            ->whereDoesntHave('loanApprovals')
            ->with(['client', 'loanProduct'])->latest('id')->limit(500)->get();
    }

    private function branches()
    {
        return DB::table('branch_offices')->where('tenant_id', $this->access->id())
            ->whereIn('id', $this->accessibleBranchIds())->orderBy('name')->get(['id', 'name']);
    }

    /** No global branch fallback: non-owner/non-admin must have an active assignment. */
    private function accessibleBranchIds(): array
    {
        $tenantId = $this->access->id();
        $userId = auth()->id();
        $membership = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($membership, 403, 'Active institution membership is required.');
        if ($membership->is_owner) {
            return DB::table('branch_offices')->where('tenant_id', $tenantId)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        $admin = DB::table('sys_user_roles as ur')->join('sys_roles as r', function ($join) {
            $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
        })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')->exists();
        if ($admin) {
            return DB::table('branch_offices')->where('tenant_id', $tenantId)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        return DB::table('branch_user_assignments as bua')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'bua.branch_id')->on('b.tenant_id', '=', 'bua.tenant_id');
            })->where('bua.tenant_id', $tenantId)->where('bua.user_id', $userId)
            ->where(function ($q) { $q->whereNull('bua.ended_at')->orWhere('bua.ended_at', '>', now()); })
            ->distinct()->pluck('bua.branch_id')->map(fn ($id) => (int) $id)->all();
    }
}
