<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Access\BranchOffice;
use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanProduct;
use App\Services\Loans\LoanApplicationService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LoanApplicationController extends Controller
{
    private const STATUSES = ['draft', 'returned', 'submitted', 'under_review', 'approved', 'rejected', 'cancelled'];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanApplicationService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.view');
        $query = LoanApplication::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->accessibleBranchIds())
            ->with(['client', 'branch', 'loanProduct']);

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('application_number', 'like', "%{$term}%")
                    ->orWhere('purpose', 'like', "%{$term}%")
                    ->orWhereHas('client', fn ($client) => $client
                        ->where('client_number', 'like', "%{$term}%")
                        ->orWhere('first_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")
                        ->orWhere('business_name', 'like', "%{$term}%"));
            });
        }
        if ($request->filled('status') && in_array($request->input('status'), self::STATUSES, true)) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('branch_id')) {
            $branchId = (int) $request->input('branch_id');
            $this->assertBranchAccess($branchId);
            $query->where('branch_id', $branchId);
        }
        return view('loans.applications.index', [
            'records' => $query->latest('id')->paginate(20)->withQueryString(),
            'branches' => $this->accessibleBranches(),
            'statuses' => self::STATUSES,
        ]);
    }

    public function create(): View
    {
        $this->access->manage('loans.create');
        return view('loans.applications.create', $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('loans.create');
        $data = $this->validatedInput($request);
        $app = $this->service->create($data);
        return redirect()->route('loans.applications.show', $app->id)
            ->with('success', 'Loan application created successfully.');
    }

    public function show(Request $request, int $id): View|StreamedResponse
    {
        $this->access->manage('loans.view');
        $record = $this->findAccessible($id)->load([
            'branch', 'client', 'group', 'loanProduct', 'assignedOfficer',
            'loanApplicationCollaterals.collateral',
            'loanApplicationGuarantors.guarantor',
            'loanApplicationDocuments.uploadedBy',
            'loanApplicationDocuments.verifiedBy',
        ]);

        // Private download through an existing, authorized show route.
        // No public storage symlink or additional route is required.
        if ($request->filled('download_document')) {
            $documentId = (int) $request->query('download_document');
            $document = $record->loanApplicationDocuments->firstWhere('id', $documentId);
            abort_unless($document, 404);
            $path = (string) $document->storage_path;
            $prefix = 'loan-applications/' . $this->access->id() . '/' . $record->uuid . '/';
            abort_unless(Str::startsWith($path, $prefix) && Storage::disk('local')->exists($path), 404);
            return Storage::disk('local')->download($path, basename($path));
        }

        return view('loans.applications.show', compact('record'));
    }

    public function edit(int $id): View
    {
        $this->access->manage('loans.update');
        $record = $this->findAccessible($id);
        abort_unless(in_array($record->status, ['draft', 'returned'], true), 403,
            'Only draft or returned applications can be edited.');
        $record->load(['loanApplicationCollaterals', 'loanApplicationGuarantors', 'loanApplicationDocuments']);
        return view('loans.applications.edit', array_merge($this->formData(), compact('record')));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('loans.update');
        $record = $this->findAccessible($id);
        $data = $this->validatedInput($request);
        $app = $this->service->update($record, $data);
        return redirect()->route('loans.applications.show', $app->id)
            ->with('success', 'Loan application updated successfully.');
    }

    /** Optional endpoint; add the POST route from README.md if needed. */
    public function submit(int $id): RedirectResponse
    {
        $this->access->manage('loans.update');
        $app = $this->service->submit($this->findAccessible($id));
        return redirect()->route('loans.applications.show', $app->id)
            ->with('success', 'Loan application submitted for review.');
    }

    private function validatedInput(Request $request): array
    {
        $tenantId = $this->access->id();
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branch_offices', 'id')->where('tenant_id', $tenantId)],
            'client_id' => ['required', 'integer', Rule::exists('client_profiles', 'id')->where('tenant_id', $tenantId)],
            'group_id' => ['nullable', 'integer', Rule::exists('client_groups', 'id')->where('tenant_id', $tenantId)],
            'loan_product_id' => ['required', 'integer', Rule::exists('loan_products', 'id')->where('tenant_id', $tenantId)],
            'requested_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'term' => ['required', 'integer', 'min:1', 'max:1200'],
            'purpose' => ['nullable', 'string', 'max:5000'],
            'metadata' => ['nullable', 'json'],
            'collaterals' => ['sometimes', 'array', 'max:200'],
            'collaterals.*' => ['array'],
            'collaterals.*.selected' => ['nullable', 'boolean'],
            'collaterals.*.pledged_value' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999999'],
            'guarantors' => ['sometimes', 'array', 'max:200'],
            'guarantors.*' => ['array'],
            'guarantors.*.selected' => ['nullable', 'boolean'],
            'guarantors.*.guaranteed_amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999999'],
            'documents' => ['sometimes', 'array', 'max:20'],
            'documents.*.document_type' => ['required', 'string', 'max:100'],
            'documents.*.file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $this->assertBranchAccess((int) $data['branch_id']);
        foreach ($data['collaterals'] ?? [] as $id => $row) {
            if (!ctype_digit((string) $id) || (int) $id < 1) {
                throw ValidationException::withMessages(['collaterals' => 'Invalid collateral identifier.']);
            }
            if (!empty($row['selected']) && empty($row['pledged_value'])) {
                throw ValidationException::withMessages(["collaterals.{$id}.pledged_value" => 'Enter a pledged value.']);
            }
        }
        foreach ($data['guarantors'] ?? [] as $id => $row) {
            if (!ctype_digit((string) $id) || (int) $id < 1) {
                throw ValidationException::withMessages(['guarantors' => 'Invalid guarantor identifier.']);
            }
            if (!empty($row['selected']) && empty($row['guaranteed_amount'])) {
                throw ValidationException::withMessages(["guarantors.{$id}.guaranteed_amount" => 'Enter a guaranteed amount.']);
            }
        }
        $data['metadata'] = filled($data['metadata'] ?? null) ? json_decode($data['metadata'], true, 512, JSON_THROW_ON_ERROR) : null;
        return $data;
    }

    private function findAccessible(int $id): LoanApplication
    {
        return LoanApplication::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->accessibleBranchIds())->findOrFail($id);
    }

    private function formData(): array
    {
        $tenantId = $this->access->id();
        $branchIds = $this->accessibleBranchIds();
        return [
            'branches' => $this->accessibleBranches(),
            'clients' => DB::table('client_profiles')->where('tenant_id', $tenantId)->whereIn('branch_id', $branchIds)->where('status', 'active')
                ->where('kyc_status', 'approved')->orderBy('client_number')->limit(1000)
                ->get(['id', 'branch_id', 'client_number', 'client_type', 'first_name', 'middle_name', 'last_name', 'business_name']),
            'groups' => DB::table('client_groups')->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $branchIds)->where('status', 'active')->orderBy('name')->limit(1000)
                ->get(['id', 'branch_id', 'name', 'group_code']),
            'products' => LoanProduct::query()->where('tenant_id', $tenantId)
                ->where('status', 'active')->orderBy('name')->get(),
            'collaterals' => DB::table('client_collaterals as c')
                ->join('client_profiles as p', function ($join) use ($tenantId) {
                    $join->on('p.id', '=', 'c.client_id')->where('p.tenant_id', '=', $tenantId);
                })->where('c.tenant_id', $tenantId)->whereIn('p.branch_id', $branchIds)
                ->orderBy('c.id')->limit(1000)->get(['c.id', 'c.client_id', 'c.collateral_type', 'c.description', 'c.estimated_value', 'c.currency_code']),
            'guarantors' => DB::table('client_guarantors')->where('tenant_id', $tenantId)
                ->where(function ($q) use ($tenantId, $branchIds) {
                    $q->whereNull('client_id')->orWhereIn('client_id', DB::table('client_profiles')
                        ->select('id')->where('tenant_id', $tenantId)->whereIn('branch_id', $branchIds));
                })->orderBy('full_name')->limit(1000)->get(['id', 'client_id', 'full_name', 'phone']),
        ];
    }

    private function accessibleBranches()
    {
        return BranchOffice::query()->where('tenant_id', $this->access->id())
            ->whereIn('id', $this->accessibleBranchIds())->orderBy('name')->get();
    }

    private function accessibleBranchIds(): array
    {
        $tenantId = $this->access->id();
        $userId = auth()->id();
        $membership = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($membership, 403, 'Active institution membership is required.');

        $admin = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
            })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')->exists();
        if ($membership->is_owner || $admin) {
            return BranchOffice::query()->where('tenant_id', $tenantId)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        return DB::table('branch_user_assignments as bua')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'bua.branch_id')->on('b.tenant_id', '=', 'bua.tenant_id');
            })->where('bua.tenant_id', $tenantId)->where('bua.user_id', $userId)
            ->where(function ($q) { $q->whereNull('bua.ended_at')->orWhere('bua.ended_at', '>', now()); })
            ->distinct()->pluck('bua.branch_id')->map(fn ($id) => (int) $id)->all();
    }

    private function assertBranchAccess(int $branchId): void
    {
        abort_unless(in_array($branchId, $this->accessibleBranchIds(), true), 403,
            'You are not authorized to access this branch.');
    }
}
