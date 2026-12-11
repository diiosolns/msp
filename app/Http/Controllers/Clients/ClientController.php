<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Models\Access\BranchOffice;
use App\Models\Clients\ClientProfile;
use App\Services\Clients\ClientService;
use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly ClientService $service
    ) {}

    /**
     * Display clients accessible to the current user.
     *
     * Institution owners and authorized administrators can
     * view clients across all branches.
     *
     * Other users can view clients only in their assigned
     * or managed branches.
     */
    public function index(Request $request): View
    {
        $this->access->manage('clients.view');

        $tenantId = $this->access->id();
        //dd($tenantId);

        $query = $this->accessibleClients($request);

        // Search by client number, name, business or phone.
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function (Builder $q) use ($search) {
                $q->where('client_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('business_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Filter by client status.
        if ($request->filled('status')) {
            $query->where(
                'status',
                $request->input('status')
            );
        }

        // Filter by KYC status.
        if ($request->filled('kyc_status')) {
            $query->where(
                'kyc_status',
                $request->input('kyc_status')
            );
        }

        // Filter by client type.
        if ($request->filled('client_type')) {
            $query->where(
                'client_type',
                $request->input('client_type')
            );
        }

        // Filter by branch, subject to access restrictions.
        if ($request->filled('branch_id')) {
            $branchId = $request->integer('branch_id');

            $this->assertBranchAccess($request, $branchId);

            $query->where('branch_id', $branchId);
        }

        $clients = $query
            ->with('branch:id,name,code')
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $branches = $this->accessibleBranches($request)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('clients.index', compact(
            'clients',
            'branches',
            'tenantId'
        ));
    }

    /**
     * Display the client registration form.
     */
    public function create(Request $request): View
    {
        $this->access->manage('clients.create');

        $branches = $this->accessibleBranches($request, 'clients.create')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        abort_if(
            $branches->isEmpty(),
            403,
            'No accessible active branch is available.'
        );

        return view('clients.create', [
            'branches'    => $branches,
            'formAction'  => route('clients.store'),
            'formMethod'  => 'POST',
        ]);
    }

    /**
     * Register a new client within the active institution.
     */
    public function store(
        StoreClientRequest $request
    ): RedirectResponse {
        $this->access->manage('clients.create');

        $tenantId = $this->access->id();
        $data = $this->profileData($request, $request->validated());
        $contacts = $this->validatedContacts($request);
        $extra = $this->validatedSupplementary($request);

        // Verify branch belongs to the active institution
        // and is accessible to the current user.
        $branchId = (int) ($data['branch_id'] ?? 0);

        $this->assertBranchAccess(
            $request,
            $branchId,
            true,
            'clients.create'
        );

        // Never trust tenant or ownership fields from input.
        unset(
            $data['id'],
            $data['tenant_id'],
            $data['uuid'],
            $data['client_number'],
            $data['registered_by'],
            $data['registered_at'],
            $data['created_at'],
            $data['updated_at']
        );
        
        

        // Generate system-controlled registration fields.
        $data['tenant_id'] = $tenantId;
        $data['branch_id'] = $branchId;
        $data['uuid'] = (string) Str::uuid();
        $data['client_number'] = $this->generateClientNumber();
        $data['registered_by'] = $request->user()->getAuthIdentifier();
        $data['registered_at'] = now();

        // Default statuses for newly registered clients.
        $data['status'] = 'pending';
        $data['kyc_status'] = 'pending';
        
        $client = $this->service->create($data, $contacts, $extra);
        //dd($data);

        return redirect()
            ->route('clients.show', $client->getKey())
            ->with(
                'success',
                'Client registered successfully.'
            );
    }

    /**
     * Display a client record.
     *
     * Both institution and branch access are verified.
     */
    public function show(
        Request $request,
        ClientProfile $client
    ): View {
        $this->access->manage('clients.view');

        $client = $this->findAccessibleClient(
            $request,
            $client
        );

        $client->load([
            'branch',
            'registeredBy', 'clientContacts', 'clientGuarantors', 'clientDocuments', 'clientCollaterals', 'clientKycReviews', 'clientAddresses', 'clientEmployment',
        ]);

        return view('clients.show', [
            'record' => $client,
        ]);
    }

    /**
     * Display the client editing form.
     */
    public function edit(
        Request $request,
        ClientProfile $client
    ): View {
        $this->access->manage('clients.update');

        $client = $this->findAccessibleClient(
            $request,
            $client,
            'clients.update'
        );

        $branches = $this->accessibleBranches($request, 'clients.update')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $client->load('clientContacts','clientAddresses','clientEmployment');
        return view('clients.edit', [
            'record'     => $client,
            'branches'   => $branches,
            'formAction' => route('clients.update', $client->getKey()),
            'formMethod' => 'PUT',
        ]);
    }

    /**
     * Update an existing client.
     */
    public function update(
        UpdateClientRequest $request,
        ClientProfile $client
    ): RedirectResponse {
        $this->access->manage('clients.update');

        $client = $this->findAccessibleClient(
            $request,
            $client,
            'clients.update'
        );

        $data = $this->profileData($request, $request->validated(), $client);
        $contacts = $this->validatedContacts($request);
        $extra = $this->validatedSupplementary($request);

        // Verify access to the destination branch if changed.
        if (array_key_exists('branch_id', $data)) {
            $this->assertBranchAccess(
                $request,
                (int) $data['branch_id'],
                true,
                'clients.update'
            );
        }

        // Prevent modification of system-controlled fields.
        unset(
            $data['id'],
            $data['tenant_id'],
            $data['uuid'],
            $data['client_number'],
            $data['registered_by'],
            $data['registered_at'],
            $data['created_at'],
            $data['updated_at']
        );

        $this->service->update($client, $data, $contacts, $extra);

        return redirect()
            ->route('clients.show', $client->getKey())
            ->with(
                'success',
                'Client information updated successfully.'
            );
    }

    private function validatedSupplementary(Request $request): array
    {
        return $request->validate([
            'country_code'=>['nullable','string','size:2','alpha'],
            'region'=>['nullable','string','max:255'],
            'district'=>['nullable','string','max:255'],
            'ward'=>['nullable','string','max:255'],
            'street'=>['nullable','string','max:255'],
            'address'=>['nullable','string','max:5000'],
            'employer_name'=>['nullable','string','max:255'],
            'employment_type'=>['nullable','string','in:employed,self_employed,contract,other'],
        ]);
    }

    /** FormRequest rules are retained; next-of-kin is separately validated because it lives in client_contacts. */
    private function validatedContacts(Request $request): array
    {
        $data = $request->validate([
            'next_of_kin'=>['nullable','array','max:20'],
            'next_of_kin.*.id'=>['nullable','integer','min:1'],
            'next_of_kin.*.full_name'=>['required','string','max:255'],
            'next_of_kin.*.relationship'=>['required','string','max:255'],
            'next_of_kin.*.phone'=>['required','string','max:255'],
            'next_of_kin.*.email'=>['nullable','email','max:255'],
            'next_of_kin.*.address'=>['nullable','string','max:5000'],
        ]);
        $contacts = $data['next_of_kin'] ?? [];
        $ids = array_filter(array_column($contacts, 'id'));
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['next_of_kin'=>'A next-of-kin record cannot be repeated.']);
        }
        return $contacts;
    }

    /** Never mass-assign virtual form fields or sensitive raw identity numbers to client_profiles. */
    private function profileData(Request $request, array $data, ?ClientProfile $client = null): array
    {
        $identity = trim((string)$request->input('identification_number',''));
        if ($identity !== '') $data['national_id_hash'] = hash_hmac('sha256',$identity,(string)config('app.key'));
        unset($data['kyc_status'], $data['status'], $data['kyc_assigned_to'], $data['kyc_submitted_by'],
            $data['kyc_decided_by'], $data['kyc_version']);
        $allowed = array_flip(Schema::getColumnListing('client_profiles'));
        return array_intersect_key($data, $allowed);
    }

    /**
     * Delete a client only when no financial records exist.
     *
     * In a financial system, deletion of clients with
     * existing loans or savings accounts is prohibited.
     */
    public function destroy(
        Request $request,
        ClientProfile $client
    ): RedirectResponse {
        $this->access->manage('clients.delete');

        $client = $this->findAccessibleClient(
            $request,
            $client
        );

        $hasFinancialRecords =
            $client->loanApplications()->exists()
            || $client->loanAccounts()->exists()
            || $client->savingsAccounts()->exists();

        if ($hasFinancialRecords) {
            return back()->withErrors([
                'client' => 'This client has financial records and cannot be deleted.',
            ]);
        }

        $this->service->delete($client);

        return redirect()
            ->route('clients.index')
            ->with(
                'success',
                'Client deleted successfully.'
            );
    }

    /**
     * Return a tenant-scoped client query with branch
     * restrictions applied.
     *
     * This method must be used for every client lookup.
     */
    private function accessibleClients(Request $request, string $permission = 'clients.view'): Builder
    {
        $query = ClientProfile::query()
            ->where('tenant_id', $this->access->id());

        // Record scope follows the permission being exercised (PermissionResolver), so a user
        // who is Cashier in one branch and Loan Officer in another edits only the latter's clients.
        if (!$this->permittedInstitutionWide($permission)) {
            $query->whereIn('branch_id', $this->access->branchIdsFor($permission));
        }

        return $query;
    }

    /**
     * Return branches in which the authenticated user may exercise $permission.
     */
    private function accessibleBranches(Request $request, string $permission = 'clients.view'): Builder
    {
        $query = BranchOffice::query()
            ->where('tenant_id', $this->access->id());

        if (!$this->permittedInstitutionWide($permission)) {
            $query->whereIn('id', $this->access->branchIdsFor($permission));
        }

        return $query;
    }

    /** Owner or institution-wide role holding $permission (not denied). Branch manager_user_id no longer grants access. */
    private function permittedInstitutionWide(string $permission): bool
    {
        $user = auth()->user();
        return $user !== null && app(\App\Services\Access\PermissionResolver::class)
            ->allowsInstitutionWide($this->access->id(), (int) $user->getAuthIdentifier(), $permission);
    }

    /**
     * Ensure a branch belongs to the current institution
     * and is accessible to the authenticated user.
     */
    private function assertBranchAccess(
        Request $request,
        int $branchId,
        bool $requireActive = false,
        string $permission = 'clients.view'
    ): void {
        abort_unless(
            $branchId > 0,
            422,
            'A valid branch is required.'
        );

        $query = $this->accessibleBranches($request, $permission)
            ->whereKey($branchId);

        if ($requireActive) {
            $query->where('status', 'active');
        }

        if (!$query->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => 'The selected branch is not available or you do not have access to it.',
            ]);
        }
    }

    /**
     * Resolve a client only from the user's accessible
     * institution and branches.
     *
     * Return 404 rather than revealing inaccessible records.
     */
    private function findAccessibleClient(
        Request $request,
        ClientProfile $client,
        string $permission = 'clients.view'
    ): ClientProfile {
        return $this->accessibleClients($request, $permission)
            ->whereKey($client->getKey())
            ->firstOrFail();
    }

    /**
     * Generate a unique client number within the institution.
     *
     * Format: CLT-XXXXXXXXXX
     */
    private function generateClientNumber(): string
    {
        $tenantId = $this->access->id();

        do {
            $number = 'CLT-' . Str::upper(Str::random(10));

            $exists = ClientProfile::query()
                ->where('tenant_id', $tenantId)
                ->where('client_number', $number)
                ->exists();
        } while ($exists);

        return $number;
    }
}
