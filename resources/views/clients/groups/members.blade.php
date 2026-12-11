@extends('layouts.tenant')

@section('title', 'Group Members')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Groups</div>
                <h2 class="page-title">Group Members</h2>
                <div class="text-secondary mt-1">{{ $record->name }} · {{ $record->group_code }}</div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="{{ route('clients.groups.show', $record->id) }}" class="btn btn-outline-secondary">Back to Group</a>
                    @if (Route::has('clients.groups.members.store') && ($canManage ?? false))
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addGroupMemberModal">
                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14" /></svg>
                            Add Member
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        @if (session('success'))
            <div class="alert alert-success" role="alert">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title">Please correct the following errors:</h4>
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            // The controller should provide $members (collection or paginator) and $availableClients.
            $groupMembers = $members ?? collect();
            $activeCount = collect($groupMembers->items() ?? (is_array($groupMembers) ? $groupMembers : $groupMembers->all()))
                ->filter(fn ($member) => $member->left_at === null)->count();
            $visibleCount = $groupMembers instanceof \Illuminate\Contracts\Pagination\Paginator
                ? $groupMembers->total()
                : $groupMembers->count();
        @endphp

        <div class="row row-cards mb-3">
            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="text-secondary">Group</div>
                        <div class="h3 mb-0">{{ $record->name }}</div>
                        <div class="text-secondary small">{{ $record->group_code }}</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="text-secondary">Members in current results</div>
                        <div class="h3 mb-0">{{ number_format($visibleCount) }}</div>
                        <div class="text-secondary small">Includes past memberships</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="text-secondary">Active in current page</div>
                        <div class="h3 mb-0">{{ number_format($activeCount) }}</div>
                        <div class="text-secondary small">Members without a leaving date</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Registered Members</h3>
                    <p class="card-subtitle">View membership details, edit roles and dates, or end a membership.</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter table-mobile-md card-table table-striped">
                    <thead>
                        <tr>
                            <th>Client</th>
                            <th>Role</th>
                            <th>Joined</th>
                            <th>Left</th>
                            <th>Status</th>
                            <th class="w-1 text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($groupMembers as $member)
                            @php
                                $client = $member->client;
                                $clientName = $client
                                    ? (trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: $client->business_name ?: 'Client #'.$client->id)
                                    : 'Client #'.$member->client_id;
                                $active = $member->left_at === null;
                            @endphp
                            <tr>
                                <td data-label="Client">
                                    <div class="fw-medium">
                                        @if ($client && Route::has('clients.show'))
                                            <a class="text-reset" href="{{ route('clients.show', $client->id) }}">{{ $clientName }}</a>
                                        @else
                                            {{ $clientName }}
                                        @endif
                                    </div>
                                    <div class="text-secondary small">{{ $client?->client_number ?? 'Client ID: '.$member->client_id }}</div>
                                </td>
                                <td data-label="Role">{{ $member->role ?: 'Member' }}</td>
                                <td data-label="Joined">{{ $member->joined_at?->format('d M Y') ?? '—' }}</td>
                                <td data-label="Left">{{ $member->left_at?->format('d M Y') ?? '—' }}</td>
                                <td data-label="Status">
                                    <span class="badge {{ $active ? 'bg-success-lt text-success' : 'bg-secondary-lt text-secondary' }}">
                                        {{ $active ? 'Active' : 'Former' }}
                                    </span>
                                </td>
                                <td data-label="Actions" class="text-end">
                                    <div class="btn-list flex-nowrap justify-content-end">
                                        @if (Route::has('clients.groups.members.update') && ($canManage ?? false))
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editMemberModal{{ $member->id }}">Edit</button>
                                        @endif
                                        @if (Route::has('clients.groups.members.destroy'))
                                            <form method="POST" action="{{ route('clients.groups.members.destroy', [$record->id, $member->id]) }}" onsubmit="return confirm('Remove this membership record? Historical membership data may be lost.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-5">
                                    <div class="text-secondary mb-2">No members have been registered for this group.</div>
                                    @if (Route::has('clients.groups.members.store') && ($canManage ?? false))
                                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addGroupMemberModal">Add First Member</button>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($groupMembers instanceof \Illuminate\Contracts\Pagination\Paginator && $groupMembers->hasPages())
                <div class="card-footer">{{ $groupMembers->links() }}</div>
            @endif
        </div>
    </div>
</div>

{{-- Add member: $availableClients should include only eligible clients from the active tenant/accessible branch. --}}
@if (Route::has('clients.groups.members.store') && ($canManage ?? false))
    <div class="modal modal-blur fade" id="addGroupMemberModal" tabindex="-1" aria-labelledby="addGroupMemberModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('clients.groups.members.store', $record->id) }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="addGroupMemberModalLabel">Add Group Member</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="new_member_client_id" class="form-label required">Client</label>
                            <select name="client_id" id="new_member_client_id" class="form-select @error('client_id') is-invalid @enderror" required>
                                <option value="">Select an eligible client</option>
                                @foreach ($availableClients ?? [] as $client)
                                    @php
                                        $displayName = trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: $client->business_name ?: 'Client #'.$client->id;
                                    @endphp
                                    <option value="{{ $client->id }}" @selected((string) old('client_id') === (string) $client->id)>
                                        {{ $client->client_number }} — {{ $displayName }}
                                    </option>
                                @endforeach
                            </select>
                            @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="new_member_role" class="form-label">Role</label>
                            <input type="text" name="role" id="new_member_role" class="form-control @error('role') is-invalid @enderror" value="{{ old('role') }}" maxlength="255" placeholder="e.g. Chairperson, Secretary, Treasurer, Member">
                            @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="new_member_joined_at" class="form-label required">Joined Date</label>
                            <input type="date" name="joined_at" id="new_member_joined_at" class="form-control @error('joined_at') is-invalid @enderror" value="{{ old('joined_at', now()->toDateString()) }}" required>
                            @error('joined_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label for="new_member_left_at" class="form-label">Left Date</label>
                            <input type="date" name="left_at" id="new_member_left_at" class="form-control @error('left_at') is-invalid @enderror" value="{{ old('left_at') }}">
                            <div class="form-hint">Leave blank while the client remains an active group member.</div>
                            @error('left_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Member</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

{{-- Each edit form updates only membership metadata; client_id and group_id are not editable. --}}
@if (Route::has('clients.groups.members.update') && ($canManage ?? false))
    @foreach ($groupMembers as $member)
        <div class="modal modal-blur fade" id="editMemberModal{{ $member->id }}" tabindex="-1" aria-labelledby="editMemberModalLabel{{ $member->id }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('clients.groups.members.update', [$record->id, $member->id]) }}">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title" id="editMemberModalLabel{{ $member->id }}">Edit Group Membership</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">Client</label>
                                <input type="text" class="form-control" value="{{ $member->client?->client_number ?? 'Client #'.$member->client_id }}" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="member_role_{{ $member->id }}" class="form-label">Role</label>
                                <input type="text" name="role" id="member_role_{{ $member->id }}" class="form-control" value="{{ old('role', $member->role) }}" maxlength="255" placeholder="e.g. Chairperson, Secretary, Treasurer, Member">
                            </div>
                            <div class="mb-3">
                                <label for="member_joined_at_{{ $member->id }}" class="form-label required">Joined Date</label>
                                <input type="date" name="joined_at" id="member_joined_at_{{ $member->id }}" class="form-control" value="{{ old('joined_at', $member->joined_at?->format('Y-m-d')) }}" required>
                            </div>
                            <div>
                                <label for="member_left_at_{{ $member->id }}" class="form-label">Left Date</label>
                                <input type="date" name="left_at" id="member_left_at_{{ $member->id }}" class="form-control" value="{{ old('left_at', $member->left_at?->format('Y-m-d')) }}">
                                <div class="form-hint">Set a date to end membership, or clear it to mark the member as active.</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
@endif
@endsection
