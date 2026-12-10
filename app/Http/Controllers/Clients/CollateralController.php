<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Clients\ClientCollateral;
use App\Models\Clients\ClientProfile;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CollateralController extends Controller
{
    public function __construct(private readonly TenantAccess $access) {}

    /** GET /clients/collaterals */
    public function index(Request $request): View
    {
        $this->access->manage('clients.view');
        $query = $this->accessibleCollaterals()->with('client');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($term) {
                $q->where('collateral_type', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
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
        if ($request->filled('collateral_type')) {
            $query->where('collateral_type', trim((string) $request->input('collateral_type')));
        }

        return view('clients.collaterals.index', [
            'records' => $query->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    /** GET /clients/collaterals/create */
    public function create(Request $request): View
    {
        $this->access->manage('clients.create');

        return view('clients.collaterals.create', [
            'clients' => $this->selectableClients($request->integer('client_id') ?: null),
        ]);
    }

    /** POST /clients/collaterals */
    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('clients.create');
        $data = $this->validatedData($request);
        $data['tenant_id'] = $this->access->id();
        $upload = $request->file('ownership_document');
        $newPath = null;

        try {
            $record = DB::transaction(function () use ($data, $upload, &$newPath) {
                $record = ClientCollateral::query()->create($data);
                if ($upload) {
                    $newPath = $this->storeOwnershipDocument($upload, $record);
                    $record->update(['ownership_document_path' => $newPath]);
                }
                return $record;
            });
        } catch (Throwable $e) {
            if ($newPath !== null) Storage::disk('local')->delete($newPath);
            throw $e;
        }

        return redirect()->route('clients.collaterals.show', $record->id)
            ->with('success', 'Collateral registered successfully.');
    }

    /** GET /clients/collaterals/{collateral}; ?download=ownership securely downloads the document. */
    public function show(Request $request, int $collateral): View|StreamedResponse
    {
        $this->access->manage('clients.view');
        $record = $this->findAccessibleCollateral($collateral);

        if ($request->query('download') === 'ownership') {
            $path = $record->ownership_document_path;
            abort_unless($path && Storage::disk('local')->exists($path), 404, 'Document not found.');
            // No public storage URL: the same tenant/branch authorization protects downloads.
            return Storage::disk('local')->download($path, basename($path));
        }

        return view('clients.collaterals.show', [
            'record' => $record->load('client'),
        ]);
    }

    /** GET /clients/collaterals/{collateral}/edit */
    public function edit(Request $request, int $collateral): View
    {
        $this->access->manage('clients.update');
        $record = $this->findAccessibleCollateral($collateral);

        return view('clients.collaterals.edit', [
            'record' => $record,
            'clients' => $this->selectableClients((int) $record->client_id),
        ]);
    }

    /** PUT/PATCH /clients/collaterals/{collateral} */
    public function update(Request $request, int $collateral): RedirectResponse
    {
        $this->access->manage('clients.update');
        $record = $this->findAccessibleCollateral($collateral);
        $data = $this->validatedData($request);
        $oldPath = $record->ownership_document_path;
        $newPath = null;
        $removeDocument = $request->boolean('remove_ownership_document');
        $upload = $request->file('ownership_document');

        try {
            DB::transaction(function () use ($record, $data, $upload, $removeDocument, &$newPath) {
                if ($upload) {
                    $newPath = $this->storeOwnershipDocument($upload, $record);
                    $data['ownership_document_path'] = $newPath;
                } elseif ($removeDocument) {
                    $data['ownership_document_path'] = null;
                }
                $record->update($data);
            });
        } catch (Throwable $e) {
            if ($newPath !== null) Storage::disk('local')->delete($newPath);
            throw $e;
        }

        if ($oldPath && ($newPath !== null || $removeDocument)) {
            Storage::disk('local')->delete($oldPath);
        }

        return redirect()->route('clients.collaterals.show', $record->id)
            ->with('success', 'Collateral updated successfully.');
    }

    /** destroy is intentionally omitted: the supplied resource route does not expose it. */

    private function validatedData(Request $request): array
    {
        $tenantId = $this->access->id();
        $data = $request->validate([
            'client_id' => ['required', 'integer', Rule::exists('client_profiles', 'id')->where('tenant_id', $tenantId)],
            'collateral_type' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'estimated_value' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'valuation_date' => ['nullable', 'date', 'before_or_equal:today'],
            'status' => ['required', Rule::in(['active', 'inactive', 'released'])],
            'ownership_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'remove_ownership_document' => ['nullable', 'boolean'],
        ]);

        $clientId = (int) $data['client_id'];
        if (!$this->accessibleClients()->whereKey($clientId)->exists()) {
            throw ValidationException::withMessages([
                'client_id' => 'The selected client is not accessible in your assigned branches.',
            ]);
        }

        // Upload and removal are handled separately, never mass assigned from request input.
        unset($data['ownership_document'], $data['remove_ownership_document']);
        $data['currency_code'] = strtoupper($data['currency_code']);
        return $data;
    }

    private function storeOwnershipDocument(\Illuminate\Http\UploadedFile $upload, ClientCollateral $record): string
    {
        $extension = strtolower($upload->extension() ?: 'bin');
        $filename = Str::random(40) . '.' . $extension;
        $path = $upload->storeAs(
            'client-collaterals/' . $this->access->id() . '/' . $record->id,
            $filename,
            'local'
        );
        if (!$path) throw new \RuntimeException('Could not save the ownership document.');
        return $path;
    }

    private function accessibleCollaterals(): Builder
    {
        $query = ClientCollateral::query()->where('tenant_id', $this->access->id());
        if (!$this->hasAllBranchAccess()) {
            $branchIds = $this->accessibleBranchIds();
            $query->whereHas('client', fn (Builder $q) => $q
                ->where('tenant_id', $this->access->id())
                ->whereIn('branch_id', $branchIds));
        }
        return $query;
    }

    private function findAccessibleCollateral(int $id): ClientCollateral
    {
        return $this->accessibleCollaterals()->findOrFail($id);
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
        $clients = $this->accessibleClients()
            ->orderBy('client_number')
            ->limit(1000)
            ->get(['id', 'client_number', 'first_name', 'middle_name', 'last_name', 'business_name']);

        if ($selectedId && !$clients->contains('id', $selectedId)) {
            $selected = $this->accessibleClients()->find($selectedId);
            if ($selected) $clients->push($selected);
        }
        return $clients;
    }

    private function hasAllBranchAccess(): bool
    {
        $tenantId = $this->access->id();
        $userId = auth()->id();
        $membership = DB::table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first(['is_owner']);

        abort_unless($membership, 403, 'Active institution membership is required.');
        if ((bool) $membership->is_owner) return true;

        return DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')
                    ->on('r.tenant_id', '=', 'ur.tenant_id');
            })
            ->where('ur.tenant_id', $tenantId)
            ->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')
            ->exists();
    }

    private function accessibleBranchIds(): array
    {
        return DB::table('branch_user_assignments as bua')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'bua.branch_id')
                    ->on('b.tenant_id', '=', 'bua.tenant_id');
            })
            ->where('bua.tenant_id', $this->access->id())
            ->where('bua.user_id', auth()->id())
            ->whereNull('bua.ended_at')
            ->distinct()
            ->pluck('bua.branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
