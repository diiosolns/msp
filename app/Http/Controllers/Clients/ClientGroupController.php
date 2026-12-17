<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Access\BranchOffice;
use App\Models\Clients\ClientGroup;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClientGroupController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access
    ) {}

    /**
     * Display client groups.
     */
    public function index(Request $request): View
    {
        $this->access->manage('clients.groups.view');

        $tenantId = $this->access->id();

        $query = ClientGroup::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $this->accessibleBranchIds())
            ->with('branch');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('group_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('branch_id')) {
            $branchId = (int) $request->input('branch_id');

            $this->assertBranchAccess($branchId);

            $query->where('branch_id', $branchId);
        }

        $records = $query
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('clients.groups.index', [
            'records' => $records,
            'branches' => $this->accessibleBranches(),
        ]);
    }

    /**
     * Display a client group.
     */
    public function show(Request $request, int $id): View
    {
        $this->access->manage('clients.groups.view');

        $record = $this->findAccessibleGroup($id);

        $record->load('branch');

        return view('clients.groups.show', [
            'record' => $record,
        ]);
    }

    /**
     * Display the create form.
     */
    public function create(Request $request): View
    {
        $this->access->manage('clients.groups.create');

        return view('clients.groups.create', [
            'branches' => $this->accessibleBranches(),
        ]);
    }

    /**
     * Store a new client group.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('clients.groups.create');

        $data = $this->validateGroup($request);

        $this->assertBranchAccess((int) $data['branch_id']);

        // Always use the active institution.
        $data['tenant_id'] = $this->access->id();

        $record = DB::transaction(function () use ($data) {
            // Left blank, the code comes from the institution's client group Number sequence.
            if (blank($data['group_code'] ?? null)) {
                $data['group_code'] = app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $data['tenant_id'], 'client_group');
            }
            return ClientGroup::query()->create($data);
        });

        return redirect()
            ->route('clients.groups.show', $record->id)
            ->with('success', 'Client group created successfully.');
    }

    /**
     * Display the edit form.
     */
    public function edit(Request $request, int $id): View
    {
        $this->access->manage('clients.groups.update');

        $record = $this->findAccessibleGroup($id);

        return view('clients.groups.edit', [
            'record' => $record,
            'branches' => $this->accessibleBranches(),
        ]);
    }

    /**
     * Update an existing client group.
     */
    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $this->access->manage('clients.groups.update');

        $record = $this->findAccessibleGroup($id);

        $data = $this->validateGroup($request, $record);

        $this->assertBranchAccess((int) $data['branch_id']);

        // Tenant ownership must never be changed; a blank code keeps the current one.
        unset($data['tenant_id']);
        if (blank($data['group_code'] ?? null)) {
            unset($data['group_code']);
        }

        DB::transaction(function () use ($record, $data) {
            $record->update($data);
        });

        return redirect()
            ->route('clients.groups.show', $record->id)
            ->with('success', 'Client group updated successfully.');
    }

    /**
     * Delete a client group.
     *
     * This method is not exposed by the current resource routes.
     */
    public function destroy(
        Request $request,
        int $id
    ): RedirectResponse {
        $this->access->manage('clients.delete');

        $record = $this->findAccessibleGroup($id);

        $hasMembers = DB::table('client_group_members')
            ->where('tenant_id', $this->access->id())
            ->where('group_id', $record->id)
            ->exists();

        if ($hasMembers) {
            return redirect()
                ->route('clients.groups.show', $record->id)
                ->with(
                    'error',
                    'This group has registered members and cannot be deleted. Consider deactivating it instead.'
                );
        }

        DB::transaction(function () use ($record) {
            $record->delete();
        });

        return redirect()
            ->route('clients.groups.index')
            ->with('success', 'Client group deleted successfully.');
    }

    /**
     * Validate group data.
     */
    private function validateGroup(
        Request $request,
        ?ClientGroup $record = null
    ): array {
        $tenantId = $this->access->id();
        \App\Services\Tenancy\ReferenceNumberGenerator::acceptSuggestion($request, 'group_code');

        return $request->validate([
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branch_offices', 'id')
                    ->where('tenant_id', $tenantId),
            ],

            'group_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('client_groups', 'group_code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($record?->id),
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'formed_at' => [
                'nullable',
                'date',
                'before_or_equal:today',
            ],

            'status' => [
                'required',
                Rule::in(['active', 'inactive']),
            ],
        ]);
    }

    /**
     * Find a group belonging to the active institution
     * and an accessible branch.
     */
    private function findAccessibleGroup(int $id): ClientGroup
    {
        return ClientGroup::query()
            ->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->accessibleBranchIds())
            ->findOrFail($id);
    }

    /**
     * Return branches accessible to the current user.
     */
    private function accessibleBranches()
    {
        return BranchOffice::query()
            ->where('tenant_id', $this->access->id())
            ->whereIn('id', $this->accessibleBranchIds())
            ->orderBy('name')
            ->get();
    }

    /**
     * Get IDs of branches accessible to the user.
     */
    private function accessibleBranchIds(): array
    {
        return app(\App\Support\TenantAccess::class)->accessibleBranchIds();
    }

    /**
     * Verify branch-level access.
     */
    private function assertBranchAccess(int $branchId): void
    {
        abort_unless(
            in_array(
                $branchId,
                $this->accessibleBranchIds(),
                true
            ),
            403,
            'You are not authorized to access this branch.'
        );
    }
}
