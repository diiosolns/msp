@extends('layouts.tenant')

@section('title', 'Client Details')

@section('content')
@php
    // The controller should eager-load these relations after checking tenant/branch access.
    $kin = $record->clientContacts->where('is_emergency', true);
    $guarantors = $record->clientGuarantors;
    $documents = $record->clientDocuments;
    $collaterals = $record->clientCollaterals;
    $displayName = trim(implode(' ', array_filter([
        $record->first_name, $record->middle_name, $record->last_name,
    ]))) ?: ($record->business_name ?: 'Client');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d M Y') : '—';
@endphp

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Client Details</div>
                <h2 class="page-title">{{ $displayName }} <x-ui.status :status="$record->kyc_status === 'verified' ? 'verified' : $record->kyc_status" :label="'KYC: '.ucwords(str_replace('_',' ',(string) $record->kyc_status))" /></h2>
                <div class="text-secondary mt-1">{{ $record->client_number }}</div>
            </div>
            <div class="col-12 col-md-auto ms-md-auto d-print-none">
                <div class="msp-actions">
                    <a href="{{ route('clients.index') }}" class="btn btn-outline-secondary">Back to Clients</a>
                    @if(app(\App\Support\TenantAccess::class)->canManage('clients.update', $record->branch_id === null ? null : (int) $record->branch_id))
                    <a href="{{ route('clients.edit', $record) }}" class="btn btn-primary">Edit Client Profile</a>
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
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <strong>Please correct the following:</strong>
                <ul class="mb-0 mt-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            $isOwner = app(\App\Support\TenantAccess::class)->isOwner();
            $isAssigned = (int)($record->kyc_assigned_to ?? 0) === (int)auth()->id();
            $kycAccess = app(\App\Support\TenantAccess::class);
            $kycBranch = $record->branch_id === null ? null : (int) $record->branch_id;
            $canVerifyKyc = $kycAccess->canManage('clients.kyc.verify', $kycBranch);
            $canSubmitKyc = $kycAccess->canManage('clients.update', $kycBranch);
            // Mirrors ClientKycWorkflowService::decide/reassign: permission in the client's branch plus owner/assignee rule.
            $kycSelfMade = (int) $record->kyc_submitted_by === (int) auth()->id() || (int) $record->registered_by === (int) auth()->id();
            $kycOverride = \App\Support\TenantPolicy::kycOwnerOverride((int) $record->tenant_id);
            // Mirrors ClientKycWorkflowService::decisionAuthority.
            $canDecide = $record->kyc_status === 'submitted' && $canVerifyKyc
                && (($isAssigned && !$kycSelfMade) || ($isOwner && $kycOverride));
            $isOwner = $isOwner && $canVerifyKyc;
            $reviewers = app(\App\Services\Clients\ClientKycWorkflowService::class)->reviewersFor($record);
            $kycUnmet = \App\Services\Clients\KycRequirements::unmet((int) $record->tenant_id, (int) $record->id);
            $events = \Illuminate\Support\Facades\DB::table('client_kyc_events')->where('tenant_id',$record->tenant_id)->where('client_id',$record->id)->orderByDesc('id')->limit(25)->get();
        @endphp
        <div class="card mb-4" id="kyc-workflow">
            <div class="card-header"><div><h3 class="card-title">KYC Onboarding & Approval</h3><div class="card-subtitle">Current status: <strong>{{ ucwords(str_replace('_',' ',(string)$record->kyc_status)) }}</strong></div></div><div class="card-actions"><a class="btn btn-outline-secondary btn-sm" href="{{ route('clients.kyc.index') }}">KYC Queue</a></div></div>
            <div class="card-body">
                <div class="row g-3 mb-3"><div class="col-md-4"><div class="text-secondary small">Registered by</div>{{ $record->registeredBy?->name ?? '—' }}</div><div class="col-md-4"><div class="text-secondary small">Assigned reviewer ID</div>{{ $reviewers->firstWhere('id',$record->kyc_assigned_to)?->name ?? 'Not assigned' }}</div><div class="col-md-4"><div class="text-secondary small">KYC submission</div>{{ $record->kyc_submitted_at?->format('d M Y H:i') ?? 'Not submitted' }}</div></div>
                @if($record->kyc_status !== 'submitted' && $canSubmitKyc)
                    <form method="POST" action="{{ route('clients.kyc.submit',$record) }}" class="row g-2 align-items-end">@csrf
                        <div class="col-md-8"><label class="form-label required">Assign KYC Reviewer</label><select name="reviewer_id" class="form-select js-kyc-select" required><option value="">Select reviewer</option>@foreach($reviewers as $reviewer)<option value="{{ $reviewer->id }}" @selected((int)old('reviewer_id') === (int)$reviewer->id)>{{ $reviewer->name }} {{ $reviewer->is_owner ? '(Institution Owner)' : '(KYC Reviewer)' }} {{ (int)$reviewer->id === (int)auth()->id() ? '— You' : '' }}</option>@endforeach</select></div>
                        <div class="col-md-4"><button type="submit" class="btn btn-primary w-100">Submit KYC for Review</button></div>
                    </form>
                @elseif($record->kyc_status === 'submitted')
                    <div class="d-flex flex-wrap gap-2">
                        @if($canDecide)<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#kycDecisionModal">Review / Approve KYC</button>@endif
                        @if($isOwner)<button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#kycReassignModal">Reassign Reviewer</button>@endif
                    </div>
                @endif
            </div>
        </div>
        {{-- Profile overview --}}
        <div class="card mb-4">
            <div class="card-body">
                <div class="row g-4 align-items-center">
                    <div class="col-auto">
                        <span class="avatar avatar-xl bg-primary-lt text-primary">
                            {{ strtoupper(substr($displayName, 0, 1)) }}
                        </span>
                    </div>
                    <div class="col">
                        <h3 class="mb-1">{{ $displayName }}</h3>
                        <div class="text-secondary">{{ $record->business_name && $record->client_type === 'business' ? $record->business_name : ucfirst((string) $record->client_type) }}</div>
                        <div class="mt-2 d-flex flex-wrap gap-2">
                            <span class="badge bg-{{ $record->status === 'active' ? 'success' : 'secondary' }}-lt">{{ ucfirst((string) $record->status) }}</span>
                            <span class="badge bg-{{ in_array($record->kyc_status, ['approved','verified'], true) ? 'success' : 'yellow' }}-lt">KYC: {{ ucfirst((string) $record->kyc_status) }}</span>
                        </div>
                    </div>
                    <div class="col-md-auto">
                        <div class="text-secondary small">Registered</div>
                        <div class="fw-medium">{{ $date($record->registered_at) }}</div>
                    </div>
                </div>
                <hr class="my-3">
                <div class="row g-3">
                    <div class="col-sm-6 col-lg-3"><div class="text-secondary small">Phone</div><div class="fw-medium">{{ $record->phone ?: '—' }}</div></div>
                    <div class="col-sm-6 col-lg-3"><div class="text-secondary small">Email</div><div class="fw-medium text-break">{{ $record->email ?: '—' }}</div></div>
                    <div class="col-sm-6 col-lg-3"><div class="text-secondary small">Branch</div><div class="fw-medium">{{ $record->branch?->name ?: '—' }}</div></div>
                    <div class="col-sm-6 col-lg-3"><div class="text-secondary small">Registered By</div><div class="fw-medium">{{ $record->registeredBy?->name ?? $record->registeredBy?->email ?? '—' }}</div></div>
                </div>
            </div>
        </div>

        <div class="card mb-4"><div class="card-header"><h3 class="card-title">Address & Employment</h3></div><div class="card-body"><div class="row g-3">
            @php($primaryAddress = $record->clientAddresses->firstWhere('is_primary',true))
            @php($employment = $record->clientEmployment->first())
            <div class="col-md-6"><div class="text-secondary small">Residential Address</div><div>{{ $primaryAddress?->address_line ?: '—' }}</div><div class="text-secondary small">{{ implode(', ',array_filter([$primaryAddress?->street,$primaryAddress?->ward,$primaryAddress?->district,$primaryAddress?->region,$primaryAddress?->country_code])) }}</div></div>
            <div class="col-md-6"><div class="text-secondary small">Employment</div><div>{{ $employment?->employer_name ?: '—' }}</div><div class="text-secondary small">{{ ucwords(str_replace('_',' ',(string)($employment?->employment_type ?? ''))) }}</div></div>
        </div></div></div>
        {{-- Quick navigation --}}
        <div class="card mb-4">
            <div class="card-body py-3">
                <div class="row g-3 text-center">
                    <div class="col-6 col-md-3"><a href="#next-of-kin" class="text-decoration-none"><div class="h2 mb-0">{{ $kin->count() }}</div><div class="text-secondary">Next of Kin</div></a></div>
                    <div class="col-6 col-md-3"><a href="#guarantors" class="text-decoration-none"><div class="h2 mb-0">{{ $guarantors->count() }}</div><div class="text-secondary">Guarantors</div></a></div>
                    <div class="col-6 col-md-3"><a href="#documents" class="text-decoration-none"><div class="h2 mb-0">{{ $documents->count() }}</div><div class="text-secondary">Documents</div></a></div>
                    <div class="col-6 col-md-3"><a href="#collaterals" class="text-decoration-none"><div class="h2 mb-0">{{ $collaterals->count() }}</div><div class="text-secondary">Collaterals</div></a></div>
                </div>
            </div>
        </div>

        {{-- Next of Kin --}}
        <div class="card mb-4" id="next-of-kin">
            <div class="card-header">
                <div><h3 class="card-title">Next of Kin / Emergency Contacts</h3><div class="card-subtitle">People to contact in an emergency.</div></div>
                <div class="card-actions">
                    @if (Route::has('clients.contacts.store'))
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addKinModal">Add Next of Kin</button>
                    @endif
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>Full Name</th><th>Relationship</th><th>Phone</th><th>Email</th><th class="w-1">Action</th></tr></thead>
                    <tbody>
                        @forelse ($kin as $contact)
                            <tr>
                                <td class="fw-medium">{{ $contact->full_name }}</td>
                                <td>{{ ucfirst((string) $contact->relationship) }}</td>
                                <td>{{ $contact->phone }}</td>
                                <td>{{ $contact->email ?: '—' }}</td>
                                <td>
                                    @if (Route::has('clients.contacts.update'))
                                        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editKin{{ $contact->id }}">Edit</button>
                                    @endif
                                </td>
                            </tr>
                        @empty

                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Guarantors --}}
        <div class="card mb-4" id="guarantors">
            <div class="card-header">
                <div><h3 class="card-title">Guarantors</h3><div class="card-subtitle">People providing guarantees for this client.</div></div>
                <div class="card-actions">
                    @if (Route::has('clients.guarantors.store'))
                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.guarantors.create', $record->branch_id === null ? null : (int) $record->branch_id))<a class="btn btn-primary btn-sm" href="{{ route('clients.guarantors.create',['client_id'=>$record->id]) }}">Add Guarantor</a>@endif
                    @endif
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>Full Name</th><th>Relationship</th><th>Phone</th><th>Occupation</th><th>Status</th><th class="w-1">Action</th></tr></thead>
                    <tbody>
                        @forelse ($guarantors as $guarantor)
                            <tr>
                                <td class="fw-medium">{{ $guarantor->full_name }}</td>
                                <td>{{ ucfirst((string) $guarantor->relationship) ?: '—' }}</td>
                                <td>{{ $guarantor->phone }}</td>
                                <td>{{ $guarantor->occupation ?: '—' }}</td>
                                <td><span class="badge bg-secondary-lt">{{ ucfirst((string) $guarantor->status) }}</span></td>
                                <td>
                                    @if (Route::has('clients.guarantors.update'))
                                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.guarantors.update', $record->branch_id === null ? null : (int) $record->branch_id))<a class="btn btn-outline-primary btn-sm" href="{{ route('clients.guarantors.edit',$guarantor->id) }}">Edit</a>@endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-4">No guarantors have been registered.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Documents --}}
        <div class="card mb-4" id="documents">
            <div class="card-header">
                <div><h3 class="card-title">Client Documents</h3><div class="card-subtitle">Identification, KYC, and supporting documents.</div></div>
                <div class="card-actions">
                    @if (Route::has('clients.documents.store'))
                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.documents.create', $record->branch_id === null ? null : (int) $record->branch_id))<a class="btn btn-primary btn-sm" href="{{ route('clients.documents.create',['client_id'=>$record->id]) }}">Upload Document</a>@endif
                    @endif
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>Document Type</th><th>Issued</th><th>Expires</th><th>Status</th><th class="w-1">Actions</th></tr></thead>
                    <tbody>
                        @forelse ($documents as $document)
                            <tr>
                                <td class="fw-medium">{{ ucwords(str_replace('_', ' ', (string) $document->document_type)) }}</td>
                                <td>{{ $date($document->issued_at) }}</td>
                                <td>{{ $date($document->expires_at) }}</td>
                                <td><span class="badge bg-secondary-lt">{{ ucfirst((string) $document->status) }}</span></td>
                                <td><div class="btn-list flex-nowrap">
                                    @if (Route::has('clients.documents.show'))
                                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('clients.documents.show', ['document'=>$document->id,'download'=>'1']) }}">Download</a>
                                    @endif
                                    @if($canDecide && $document->status !== 'verified')
                                        <button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#verifyDocument{{ $document->id }}">Verify</button>
                                    @endif
                                    @if (Route::has('clients.documents.update'))
                                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.documents.update', $record->branch_id === null ? null : (int) $record->branch_id))<a class="btn btn-outline-primary btn-sm" href="{{ route('clients.documents.edit',$document->id) }}">Edit</a>@endif
                                    @endif
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">No documents have been uploaded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Collaterals --}}
        <div class="card mb-4" id="collaterals">
            <div class="card-header">
                <div><h3 class="card-title">Collaterals</h3><div class="card-subtitle">Assets pledged as security.</div></div>
                <div class="card-actions">
                    @if (Route::has('clients.collaterals.store'))
                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.collaterals.create', $record->branch_id === null ? null : (int) $record->branch_id))<a class="btn btn-primary btn-sm" href="{{ route('clients.collaterals.create',['client_id'=>$record->id]) }}">Add Collateral</a>@endif
                    @endif
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>Type</th><th>Description</th><th class="text-end">Estimated Value</th><th>Valuation Date</th><th>Status</th><th class="w-1">Action</th></tr></thead>
                    <tbody>
                        @forelse ($collaterals as $collateral)
                            <tr>
                                <td class="fw-medium">{{ ucwords(str_replace('_', ' ', (string) $collateral->collateral_type)) }}</td>
                                <td>{{ strlen((string) $collateral->description) > 90 ? substr((string) $collateral->description, 0, 87).'...' : $collateral->description }}</td>
                                <td class="text-end"><x-ui.money :amount="$collateral->estimated_value" :currency="$collateral->currency_code ?: 'TZS'" :decimals="2" /></td>
                                <td>{{ $date($collateral->valuation_date) }}</td>
                                <td><span class="badge bg-secondary-lt">{{ ucfirst((string) $collateral->status) }}</span></td>
                                <td>
                                    @if (Route::has('clients.collaterals.update'))
                                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.collaterals.update', $record->branch_id === null ? null : (int) $record->branch_id))<a class="btn btn-outline-primary btn-sm" href="{{ route('clients.collaterals.edit',$collateral->id) }}">Edit</a>@endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-4">No collaterals have been registered.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- ADD: NEXT OF KIN --}}
@if (Route::has('clients.contacts.store'))
<div class="modal modal-blur fade" id="addKinModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document"><div class="modal-content">
        <form method="POST" action="{{ route('clients.contacts.store', $record) }}">
            @csrf
            <input type="hidden" name="is_emergency" value="1">
            <div class="modal-header"><h5 class="modal-title">Add Next of Kin</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div class="row g-3">
                <div class="col-md-6"><label class="form-label required">Full Name</label><input placeholder="e.g. Amina Juma" name="full_name" class="form-control" required maxlength="255"></div>
                <div class="col-md-6"><label class="form-label required">Relationship</label><x-ui.select name="relationship" id="kin-new-relationship" :options="\App\Support\FormOptions::relationships()" required other placeholder="Select relationship…" other-placeholder="Type the relationship" /></div>
                <div class="col-md-6"><label class="form-label required">Phone</label><input placeholder="e.g. 0712345678" type="tel" name="phone" class="form-control" required maxlength="255"></div>
                <div class="col-md-6"><label class="form-label">Email</label><input placeholder="e.g. amina@example.com" type="email" name="email" class="form-control" maxlength="255"></div>
                <div class="col-12"><label class="form-label">Address</label><textarea placeholder="e.g. Mbezi Beach, Dar es Salaam" name="address" class="form-control" rows="2"></textarea></div>
            </div></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Contact</button></div>
        </form>
    </div></div>
</div>
@endif

{{-- EDIT: NEXT OF KIN --}}
@if (Route::has('clients.contacts.update'))
@foreach ($kin as $contact)
<div class="modal modal-blur fade" id="editKin{{ $contact->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document"><div class="modal-content">
        <form method="POST" action="{{ route('clients.contacts.update', [$record, $contact]) }}">
            @csrf @method('PUT')
            <input type="hidden" name="is_emergency" value="1">
            <div class="modal-header"><h5 class="modal-title">Edit Next of Kin</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div class="row g-3">
                <div class="col-md-6"><label class="form-label required">Full Name</label><input placeholder="e.g. Amina Juma" name="full_name" value="{{ $contact->full_name }}" class="form-control" required maxlength="255"></div>
                <div class="col-md-6"><label class="form-label required">Relationship</label><x-ui.select name="relationship" id="kin-{{ $contact->id }}-relationship" :options="\App\Support\FormOptions::relationships()" :value="$contact->relationship" required other placeholder="Select relationship…" other-placeholder="Type the relationship" /></div>
                <div class="col-md-6"><label class="form-label required">Phone</label><input placeholder="e.g. 0712345678" type="tel" name="phone" value="{{ $contact->phone }}" class="form-control" required maxlength="255"></div>
                <div class="col-md-6"><label class="form-label">Email</label><input placeholder="e.g. amina@example.com" type="email" name="email" value="{{ $contact->email }}" class="form-control" maxlength="255"></div>
                <div class="col-12"><label class="form-label">Address</label><textarea placeholder="e.g. Mbezi Beach, Dar es Salaam" name="address" class="form-control" rows="2">{{ $contact->address }}</textarea></div>
            </div></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Changes</button></div>
        </form>
    </div></div>
</div>
@endforeach
@endif

@if($record->kyc_status === 'submitted' && $canDecide)
<div class="modal modal-blur fade" id="kycDecisionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('clients.kyc.decision',$record) }}">@csrf<input type="hidden" name="kyc_version" value="{{ (int) $record->kyc_version }}">
    <div class="modal-header"><h5 class="modal-title">KYC Review & Decision</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    @if(!empty($kycUnmet))<div class="alert alert-warning m-3 mb-0"><strong>Approval blocked until:</strong><ul class="mb-0">@foreach($kycUnmet as $reason)<li>{{ $reason }}</li>@endforeach</ul></div>@endif
    <div class="modal-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label required">Decision</label><select name="decision" class="form-select js-kyc-select" required><option value="approved">Approve</option><option value="needs_review">Needs Further Review</option><option value="rejected">Reject</option></select></div>
        <div class="col-md-6"><label class="form-label required">Review Type</label><select name="review_type" class="form-select js-kyc-select" required><option value="initial">Initial</option><option value="periodic">Periodic</option><option value="enhanced">Enhanced</option><option value="event_driven">Event Driven</option></select></div>
        <div class="col-md-6"><label class="form-label">Risk Score (0–100)</label><input placeholder="e.g. 25" type="number" min="0" max="100" step="0.01" name="risk_score" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Next Review</label><input type="date" name="next_review_at" class="form-control" min="{{ now()->addDay()->toDateString() }}"></div>
        <div class="col-12"><label class="form-label required">Findings / Decision Reason</label><textarea placeholder="e.g. ID verified against NIDA; address confirmed by visit" name="findings" class="form-control" rows="3" required minlength="10"></textarea></div>
        @if($isOwner)<div class="col-12"><label class="form-label">Owner Override Reason (required for self-approval or overriding assignment)</label><textarea name="override_reason" class="form-control" rows="2" placeholder="Explain why the institution owner is approving their own submission or overriding assignment"></textarea></div>@endif
        <div class="col-12 text-secondary small">Approval requires at least one verified, unexpired identity document and a next-of-kin contact. Decisions are permanent history entries.</div>
    </div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Record Decision</button></div>
</form></div></div>
@endif
@if($record->kyc_status === 'submitted' && $isOwner)
<div class="modal modal-blur fade" id="kycReassignModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('clients.kyc.reassign',$record) }}">@csrf<input type="hidden" name="kyc_version" value="{{ (int) $record->kyc_version }}">
<div class="modal-header"><h5 class="modal-title">Reassign KYC Reviewer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">
<label class="form-label required">Reviewer</label><select name="reviewer_id" class="form-select js-kyc-select" required><option value="">Select reviewer</option>@foreach($reviewers as $reviewer)<option value="{{ $reviewer->id }}" @selected((int)$record->kyc_assigned_to === (int)$reviewer->id)>{{ $reviewer->name }} {{ $reviewer->is_owner ? '(Institution Owner)' : '' }} {{ (int)$reviewer->id === (int)auth()->id() ? '— You' : '' }}</option>@endforeach</select>
<label class="form-label required mt-3">Reason</label><textarea placeholder="e.g. ID photo unreadable" name="reason" class="form-control" required minlength="10" rows="3"></textarea>
</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Reassign</button></div></form></div></div>
@endif
@if($record->kyc_status === 'submitted' && $canDecide)
@foreach($documents as $document)
@if($document->status !== 'verified')
<div class="modal modal-blur fade" id="verifyDocument{{ $document->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('clients.documents.verify',[$record,$document]) }}">@csrf<input type="hidden" name="kyc_version" value="{{ (int) $record->kyc_version }}">
<div class="modal-header"><h5 class="modal-title">Verify {{ \App\Support\FormOptions::documentTypeLabel($document->document_type) }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">
<label class="form-label required">Verification Decision</label><select name="decision" class="form-select js-kyc-select" required><option value="verified">Verified</option><option value="rejected">Rejected</option></select>
<label class="form-label required mt-3">Verification Notes</label><textarea placeholder="e.g. Original ID seen at branch" name="notes" class="form-control" required minlength="5" rows="3"></textarea>
<div class="text-secondary small mt-2">Open the private document download to inspect the evidence before verifying.</div></div><div class="modal-footer"><button class="btn btn-primary">Save Verification</button></div></form></div></div>
@endif
@endforeach
@endif
<div class="container-xl pb-4"><div class="card"><div class="card-header"><h3 class="card-title">KYC Workflow History</h3></div><div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>Time</th><th>Action</th><th>Status</th><th>Actor ID</th><th>Notes</th></tr></thead><tbody>@forelse($events as $event)<tr><td>{{ $event->created_at }}</td><td>{{ ucwords(str_replace('_',' ',$event->action)) }}</td><td>{{ $event->to_status }}</td><td>{{ $event->actor_id }}</td><td>{{ $event->notes ?: '—' }}</td></tr>@empty<tr><td colspan="5" class="text-secondary">No KYC workflow events yet.</td></tr>@endforelse</tbody></table></div></div></div>
@include('partials.assets.tom-select')
@push('scripts')
<script>document.addEventListener('DOMContentLoaded',()=>{if(!window.TomSelect)return;document.querySelectorAll('select.js-kyc-select').forEach(el=>{if(!el.tomselect)new TomSelect(el,{create:false,allowEmptyOption:true});});});</script>
@endpush

@endsection
