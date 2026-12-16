<?php

declare(strict_types=1);

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Clients\ClientGroup;
use App\Models\Clients\ClientGroupMember;
use App\Models\Clients\ClientProfile;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Group membership with dated periods. Memberships are never deleted: a member leaves by setting left_at,
 * which keeps the history used by group loan applications (LoanApplicationService::checkReferences).
 */
final class ClientGroupMemberController extends Controller
{
    public function __construct(private readonly TenantAccess $access) {}

    /** GET /clients/groups/{group}/members */
    public function index(int $group): View
    {
        $record = $this->group($group, 'clients.groups.view');
        $members = ClientGroupMember::query()->where('tenant_id', $this->access->id())->where('group_id', $record->id)
            ->with('client')->orderByRaw('left_at IS NOT NULL')->orderBy('joined_at')->orderBy('id')->paginate(50);
        $canManage = $this->access->canManage('clients.groups.update', (int) $record->branch_id);
        $available = $canManage ? ClientProfile::query()->where('tenant_id', $this->access->id())
            ->where('branch_id', $record->branch_id)->whereIn('status', ['active', 'pending'])
            ->whereNotIn('id', DB::table('client_group_members')->where('tenant_id', $this->access->id())
                ->where('group_id', $record->id)->where(fn ($q) => $q->whereNull('left_at')->orWhere('left_at', '>=', today()))
                ->select('client_id'))
            ->orderBy('client_number')->limit(1000)->get(['id', 'client_number', 'first_name', 'middle_name', 'last_name', 'business_name'])
            : collect();
        return view('clients.groups.members', ['record' => $record, 'members' => $members,
            'availableClients' => $available, 'canManage' => $canManage]);
    }

    /** POST /clients/groups/{group}/members */
    public function store(Request $request, int $group): RedirectResponse
    {
        $data = $this->validated($request, true);
        DB::transaction(function () use ($group, $data) {
            $record = $this->group($group, 'clients.groups.update', true);
            $client = ClientProfile::query()->where('tenant_id', $this->access->id())->whereKey($data['client_id'])->first();
            if (!$client || (int) $client->branch_id !== (int) $record->branch_id) {
                throw ValidationException::withMessages(['client_id' => 'The client must belong to the group\'s branch.']);
            }
            if (!in_array($client->status, ['active', 'pending'], true)) {
                throw ValidationException::withMessages(['client_id' => "A client with status \"{$client->status}\" cannot join a group."]);
            }
            $this->assertDates($record, $data);
            $this->assertNoOverlap((int) $record->id, (int) $client->id, $data['joined_at'], $data['left_at'] ?? null);
            $member = ClientGroupMember::query()->create(['tenant_id' => $this->access->id(), 'group_id' => $record->id,
                'client_id' => $client->id, 'role' => $data['role'] ?? null, 'joined_at' => $data['joined_at'],
                'left_at' => $data['left_at'] ?? null]);
            $this->access->record('client.group.member.added', 'client_group_members', (int) $member->id, null,
                $member->only(['group_id', 'client_id', 'role', 'joined_at', 'left_at']));
        }, 3);
        return redirect()->route('clients.groups.members', $group)->with('success', 'Member added.');
    }

    /** PUT /clients/groups/{group}/members/{member}: role and dates only; client and group are immutable. */
    public function update(Request $request, int $group, int $member): RedirectResponse
    {
        $data = $this->validated($request, false);
        DB::transaction(function () use ($group, $member, $data) {
            $record = $this->group($group, 'clients.groups.update', true);
            $row = ClientGroupMember::query()->where('tenant_id', $this->access->id())->where('group_id', $record->id)
                ->whereKey($member)->lockForUpdate()->firstOrFail();
            $this->assertDates($record, $data);
            $this->assertNoOverlap((int) $record->id, (int) $row->client_id, $data['joined_at'], $data['left_at'] ?? null, (int) $row->id);
            $before = $row->only(['role', 'joined_at', 'left_at']);
            $row->update(['role' => $data['role'] ?? null, 'joined_at' => $data['joined_at'], 'left_at' => $data['left_at'] ?? null]);
            $this->access->record('client.group.member.updated', 'client_group_members', (int) $row->id, $before,
                $row->only(['role', 'joined_at', 'left_at']));
        }, 3);
        return redirect()->route('clients.groups.members', $group)->with('success', 'Membership updated.');
    }

    private function validated(Request $request, bool $creating): array
    {
        \App\Support\FormOptions::resolveOther($request, 'role');
        return $request->validate([
            'client_id' => [$creating ? 'required' : 'prohibited', 'integer', 'min:1'],
            'role' => ['nullable', 'string', 'max:255'],
            'joined_at' => ['required', 'date', 'before_or_equal:today'],
            'left_at' => ['nullable', 'date', 'after_or_equal:joined_at'],
        ]);
    }

    private function group(int $id, string $permission, bool $lock = false): ClientGroup
    {
        $this->access->manage($permission);
        $query = ClientGroup::query()->where('tenant_id', $this->access->id())->whereKey($id);
        if ($lock) $query->lockForUpdate();
        $group = $query->firstOrFail();
        // Branch-level: the permission must be held in the group's branch; otherwise the group is not visible.
        abort_unless($this->access->canManage($permission, (int) $group->branch_id), 404);
        return $group;
    }

    private function assertDates(ClientGroup $group, array $data): void
    {
        if ($group->formed_at && $data['joined_at'] < $group->formed_at->format('Y-m-d')) {
            throw ValidationException::withMessages(['joined_at' => 'Members cannot join before the group was formed.']);
        }
    }

    /** One membership period per client and group at a time: periods [joined_at, left_at] may not overlap. */
    private function assertNoOverlap(int $groupId, int $clientId, string $joined, ?string $left, ?int $exceptId = null): void
    {
        $overlap = DB::table('client_group_members')->where('tenant_id', $this->access->id())->where('group_id', $groupId)
            ->where('client_id', $clientId)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(fn ($q) => $q->whereNull('left_at')->orWhere('left_at', '>=', $joined))
            ->when($left !== null, fn ($q) => $q->where('joined_at', '<=', $left))
            ->lockForUpdate()->exists();
        if ($overlap) throw ValidationException::withMessages(['joined_at' => 'This membership period overlaps an existing membership of the same client.']);
    }
}
