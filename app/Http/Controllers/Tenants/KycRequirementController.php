<?php
namespace App\Http\Controllers\Tenants;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\TenantKycRequirement;
use App\Services\Tenants\TenantKycRequirementService;
use App\Services\Tenants\TenantManagementAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KycRequirementController extends Controller
{
    public function __construct(private readonly TenantManagementAccess $access,
        private readonly TenantKycRequirementService $service) {}

    public function index(Request $request): View
    {
        $this->access->view('kyc');
        $query = TenantKycRequirement::query()->where('tenant_id', $this->access->id());
        if ($request->filled('q')) $query->where('document_type', 'like', '%' . $request->input('q') . '%');
        $requirements = $query->orderBy('document_type')->paginate(20)->withQueryString();
        return view('tenants.kyc-requirements.index', compact('requirements'));
    }

    public function show(string|int $kyc_requirement): View
    {
        $this->access->view('kyc');
        $record = $this->service->find(TenantManagementAccess::routeId($kyc_requirement));
        return view('tenants.kyc-requirements.show', compact('record'));
    }

    public function create(): View
    {
        $this->access->manage('kyc', 'create');
        $record = null;
        return view('tenants.kyc-requirements.form', compact('record'));
    }

    public function store(Request $request): RedirectResponse
    {
        $record = $this->service->save($this->validated($request));
        return redirect()->route('tenant.kyc-requirements.show', $record->id)->with('success', 'KYC requirement created.');
    }

    public function edit(string|int $kyc_requirement): View
    {
        $this->access->manage('kyc');
        $record = $this->service->find(TenantManagementAccess::routeId($kyc_requirement));
        return view('tenants.kyc-requirements.form', compact('record'));
    }

    public function update(Request $request, string|int $kyc_requirement): RedirectResponse
    {
        $record = $this->service->save($this->validated($request), TenantManagementAccess::routeId($kyc_requirement));
        return redirect()->route('tenant.kyc-requirements.show', $record->id)->with('success', 'KYC requirement updated.');
    }

    private function validated(Request $request): array
    {
        $this->access->manage('kyc');
        // Document type comes from the shared list (FormOptions::documentTypes). Validation rules are no longer edited
        // here: the system never applied them, so the form hides them and saving keeps whatever is stored.
        $id = $request->route('kyc_requirement');
        $current = $id ? $this->service->find(TenantManagementAccess::routeId($id))->document_type : null;
        return $request->validate([
            'document_type' => ['required','string','max:255','regex:/^[a-zA-Z0-9._-]+$/',
                \App\Support\FormOptions::rule(\App\Support\FormOptions::documentTypes(), $current)],
            'is_required' => ['required','boolean'],
            'expiry_required' => ['required','boolean'],
        ]);
    }
}
