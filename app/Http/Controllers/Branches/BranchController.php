<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Support\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BranchController extends Controller
{
    private const TABLE = 'branch_offices';

    public function __construct(
        private readonly TenantAccess $access
    ) {}

    /**
     * Display branches accessible to the current user.
     */
    public function index(Request $request): View
    {
        $this->access->manage('branches.view');

        $query = $this->accessibleBranches($request);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $branches = $query
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('branches.index', compact('branches'));
    }

    /**
     * Display the branch registration form.
     */
    public function create(): View
    {
        $this->access->manage('branches.create');
        $this->assertInstitutionWideAccess();

        return view('branches.create', [
            'formAction' => route('branches.store'),
            'formMethod' => 'POST',
        ]);
    }

    /**
     * Store a new branch within the active institution.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('branches.create');
        $this->assertInstitutionWideAccess();

        $tenantId = $this->access->id();

        $data = $this->validateBranch($request);

        $branchId = DB::transaction(function () use ($data, $tenantId) {
            return DB::table(self::TABLE)->insertGetId([
                'tenant_id' => $tenantId,
                'code' => $this->generateBranchCode($tenantId),
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'status' => $data['status'] ?? 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()
            ->route('branches.show', $branchId)
            ->with('success', 'Branch created successfully.');
    }

    /**
     * Display a branch within the active institution.
     */
    public function show(Request $request, int $id): View
    {
        $this->access->manage('branches.view');

        $branch = $this->findAccessibleBranch($request, $id);

        return view('branches.show', [
            'record' => $branch,
        ]);
    }

    /**
     * Display the branch editing form.
     */
    public function edit(Request $request, int $id): View
    {
        $this->access->manage('branches.update');
        $this->assertInstitutionWideAccess();

        $branch = $this->findAccessibleBranch($request, $id);

        return view('branches.edit', [
            'record' => $branch,
            'formAction' => route('branches.update', $id),
            'formMethod' => 'PUT',
        ]);
    }

    /**
     * Update branch information.
     */
    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $this->access->manage('branches.update');
        $this->assertInstitutionWideAccess();

        $branch = $this->findAccessibleBranch($request, $id);
        $data = $this->validateBranch($request);

        DB::table(self::TABLE)
            ->where('tenant_id', $this->access->id())
            ->where('id', $branch->id)
            ->update([
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'status' => $data['status'] ?? $branch->status,
                'updated_at' => now(),
            ]);

        return redirect()
            ->route('branches.show', $id)
            ->with('success', 'Branch updated successfully.');
    }

    /**
     * Delete a branch only when it has no dependent records.
     */
    public function destroy(
        Request $request,
        int $id
    ): RedirectResponse {
        $this->access->manage('branches.delete');
        $this->assertInstitutionWideAccess();

        $branch = $this->findAccessibleBranch($request, $id);
        $tenantId = $this->access->id();

        // Prevent deletion of branches with registered clients.
        $hasClients = DB::table('client_profiles')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branch->id)
            ->exists();

        if ($hasClients) {
            throw ValidationException::withMessages([
                'branch' => 'This branch has registered clients and cannot be deleted.',
            ]);
        }

        // Prevent deletion while staff assignments exist.
        $hasAssignments = DB::table('branch_user_assignments')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branch->id)
            ->exists();

        if ($hasAssignments) {
            throw ValidationException::withMessages([
                'branch' => 'This branch has staff assignments and cannot be deleted.',
            ]);
        }

        DB::table(self::TABLE)
            ->where('tenant_id', $tenantId)
            ->where('id', $branch->id)
            ->delete();

        return redirect()
            ->route('branches.index')
            ->with('success', 'Branch deleted successfully.');
    }

    /**
     * Return branches visible to the current user.
     */
    private function accessibleBranches(Request $request)
    {
        $tenantId = $this->access->id();

        $query = DB::table(self::TABLE)
            ->where('tenant_id', $tenantId);

        if (!$this->hasInstitutionWideAccess($request)) {
            $query->whereIn(
                'id',
                $this->assignedBranchIds($request)
            );
        }

        return $query;
    }

    /**
     * Resolve a branch within the user's accessible scope.
     */
    private function findAccessibleBranch(
        Request $request,
        int $id
    ): object {
        return $this->accessibleBranches($request)
            ->where('id', $id)
            ->firstOrFail();
    }

    /**
     * Determine whether the current user is an institution owner.
     *
     * Additional institution-wide administrative roles can
     * be added through the permission system.
     */
    private function hasInstitutionWideAccess(Request $request): bool
    {
        return DB::table('tenant_users')
            ->where('tenant_id', $this->access->id())
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->where('status', 'active')
            ->where('is_owner', true)
            ->exists();
    }

    /**
     * Require institution-wide access for branch administration.
     */
    private function assertInstitutionWideAccess(): void
    {
        abort_unless(
            $this->hasInstitutionWideAccess(request()),
            403,
            'Institution-wide branch administration access is required.'
        );
    }

    /**
     * Retrieve branches assigned to the current user.
     */
    private function assignedBranchIds(Request $request): array
    {
        $tenantId = $this->access->id();
        $userId = $request->user()->getAuthIdentifier();

        $assigned = DB::table('branch_user_assignments')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->whereNull('ended_at')
            ->pluck('branch_id');

        $managed = DB::table(self::TABLE)
            ->where('tenant_id', $tenantId)
            ->where('manager_user_id', $userId)
            ->pluck('id');

        return $assigned
            ->merge($managed)
            ->unique()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Validate branch registration and update input.
     */
    private function validateBranch(Request $request): array
    {
        return Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'status' => [
                'nullable',
                Rule::in(['active', 'inactive']),
            ],
        ])->validate();
    }

    /**
     * Generate a unique branch code within the institution.
     *
     * Example: BRN-A4F92D
     */
    private function generateBranchCode(int $tenantId): string
    {
        do {
            $code = 'BRN-' . Str::upper(Str::random(6));

            $exists = DB::table(self::TABLE)
                ->where('tenant_id', $tenantId)
                ->where('code', $code)
                ->exists();
        } while ($exists);

        return $code;
    }
}
