<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Clients\ClientGuarantor;
use App\Models\Clients\ClientProfile;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GuarantorController extends Controller
{
    public function __construct(private readonly TenantAccess $access) {}

    /** GET /clients/guarantors */
    public function index(Request $request): View
    {
        $this->authorizeCode('clients.guarantors.view');

        $query = $this->accessibleGuarantors()->with('client');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($term) {
                $q->where('full_name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('relationship', 'like', "%{$term}%")
                    ->orWhereHas('client', function (Builder $client) use ($term) {
                        $client->where('client_number', 'like', "%{$term}%")
                            ->orWhere('business_name', 'like', "%{$term}%")
                            ->orWhere('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('client_id')) {
            $query->where('client_id', (int) $request->input('client_id'));
        }

        return view('clients.guarantors.index', [
            'records' => $query->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    /** GET /clients/guarantors/create */
    public function create(Request $request): View
    {
        $this->authorizeCode('clients.guarantors.create');

        return view('clients.guarantors.create', [
            'clients' => $this->selectableClients(),
            'canLeaveUnassigned' => $this->hasAllBranchAccess(),
        ]);
    }

    /** POST /clients/guarantors */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeCode('clients.guarantors.create');
        $data = $this->validatedData($request);
        $data['tenant_id'] = $this->access->id();

        $record = DB::transaction(fn () => ClientGuarantor::query()->create($data));

        return redirect()->route('clients.guarantors.show', $record->id)
            ->with('success', 'Guarantor registered successfully.');
    }

    /** GET /clients/guarantors/{guarantor} */
    public function show(Request $request, int $guarantor): View
    {
        $this->authorizeCode('clients.guarantors.view');

        return view('clients.guarantors.show', [
            'record' => $this->findAccessibleGuarantor($guarantor)->load('client'),
        ]);
    }

    /** GET /clients/guarantors/{guarantor}/edit */
    public function edit(Request $request, int $guarantor): View
    {
        $this->authorizeCode('clients.guarantors.update');

        $record = $this->findAccessibleGuarantor($guarantor);

        return view('clients.guarantors.edit', [
            'record' => $record,
            'clients' => $this->selectableClients($record->client_id),
            'canLeaveUnassigned' => $this->hasAllBranchAccess(),
        ]);
    }

    /** PUT/PATCH /clients/guarantors/{guarantor} */
    public function update(Request $request, int $guarantor): RedirectResponse
    {
        $this->authorizeCode('clients.guarantors.update');
        $record = $this->findAccessibleGuarantor($guarantor);
        $data = $this->validatedData($request, $record);

        DB::transaction(fn () => $record->update($data));

        return redirect()->route('clients.guarantors.show', $record->id)
            ->with('success', 'Guarantor updated successfully.');
    }

    /** Your resource intentionally excludes destroy. */

    private function validatedData(Request $request, ?ClientGuarantor $record = null): array
    {
        $tenantId = $this->access->id();
        \App\Support\FormOptions::resolveOther($request, 'relationship');

        $data = $request->validate([
            'client_id' => [
                'nullable', 'integer',
                Rule::exists('client_profiles', 'id')->where('tenant_id', $tenantId),
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:5000'],
            'relationship' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'monthly_income' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            // This is the raw identity reference entered by staff, NOT a database column.
            // Only its keyed digest is stored in identity_hash.
            'identity_number' => ['nullable', 'string', 'max:150'],
        ]);

        $clientId = isset($data['client_id']) ? (int) $data['client_id'] : null;
        if ($clientId !== null) {
            $allowed = $this->accessibleClients()->whereKey($clientId)->exists();
            if (!$allowed) {
                throw ValidationException::withMessages([
                    'client_id' => 'The selected client is not accessible in your assigned branches.',
                ]);
            }
        } elseif (!$this->hasAllBranchAccess()) {
            throw ValidationException::withMessages([
                'client_id' => 'Select a client from an accessible branch.',
            ]);
        }

        $rawIdentity = trim((string) ($data['identity_number'] ?? ''));
        unset($data['identity_number']);
        if ($rawIdentity !== '') {
            // Stable keyed digest; do not persist the original identifier.
            $data['identity_hash'] = hash_hmac('sha256', $rawIdentity, (string) config('app.key'));
        } elseif ($record === null) {
            $data['identity_hash'] = null;
        }
        // When editing, a blank identity input preserves the existing hash.

        $data['client_id'] = $clientId;
        return $data;
    }

    private function accessibleGuarantors(): Builder
    {
        $query = ClientGuarantor::query()->where('tenant_id', $this->access->id());
        if (!$this->hasAllBranchAccess()) {
            $branchIds = $this->accessibleBranchIds();
            $query->whereHas('client', fn (Builder $q) => $q
                ->where('tenant_id', $this->access->id())
                ->whereIn('branch_id', $branchIds));
        }
        return $query;
    }

    private function findAccessibleGuarantor(int $id): ClientGuarantor
    {
        return $this->accessibleGuarantors()->findOrFail($id);
    }

    private function accessibleClients(): Builder
    {
        $query = ClientProfile::query()->where('tenant_id', $this->access->id());
        if (!$this->hasAllBranchAccess()) {
            $query->whereIn('branch_id', $this->accessibleBranchIds());
        }
        return $query;
    }

    private function selectableClients(?int $selectedId = null)
    {
        // Cap dropdown size to keep pages responsive. Validation still accepts
        // any accessible client ID; increase this or use AJAX search for large datasets.
        $query = $this->accessibleClients()->orderBy('client_number')->limit(1000);
        $clients = $query->get(['id', 'client_number', 'first_name', 'middle_name', 'last_name', 'business_name']);

        if ($selectedId !== null && !$clients->contains('id', $selectedId)) {
            $selected = $this->accessibleClients()->find($selectedId);
            if ($selected) $clients->push($selected);
        }
        return $clients;
    }

    /** Permission exercised by the current action: record scope follows it (PermissionResolver). */
    private string $code = 'clients.guarantors.view';

    private function authorizeCode(string $code): void
    {
        $this->code = $code;
        $this->access->manage($code);
    }

    private function hasAllBranchAccess(): bool
    {
        $user = auth()->user();
        return $user !== null && app(\App\Services\Access\PermissionResolver::class)
            ->allowsInstitutionWide($this->access->id(), (int) $user->getAuthIdentifier(), $this->code);
    }

    /** Branches where the current action's permission is held; ended/future assignments excluded. */
    private function accessibleBranchIds(): array
    {
        return $this->access->branchIdsFor($this->code);
    }
}
