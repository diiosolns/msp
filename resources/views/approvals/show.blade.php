@extends('layouts.app')
@section('title', 'Review Approval')
@section('content')
<div class="container-xl py-3">
    @include('approvals.partials.header')
    <div class="mb-3"><a href="{{ route('approvals.index') }}" class="btn btn-outline-secondary btn-sm">Back to queue</a></div>
    <div class="row row-cards">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Application {{ $record->application_number }}</h3><div class="card-actions"><span class="badge bg-azure-lt">{{ ucfirst(str_replace('_', ' ', $record->status)) }}</span></div></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-sm-6"><div class="subheader">Institution branch</div><div class="fw-semibold">{{ $record->branch_name }}</div></div>
                        <div class="col-sm-6"><div class="subheader">Loan product</div><div class="fw-semibold">{{ $record->product_name }}</div></div>
                        <div class="col-sm-6"><div class="subheader">Requested amount</div><div class="h2 mb-0">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->requested_amount, 2) }}</div></div>
                        <div class="col-sm-6"><div class="subheader">Submitted</div><div>{{ $record->submitted_at ? \Illuminate\Support\Carbon::parse($record->submitted_at)->format('d M Y, H:i') : 'Not recorded' }}</div></div>
                        <div class="col-sm-6"><div class="subheader">Assigned officer ID</div><div>{{ $record->assigned_officer_id ?? 'Not assigned' }}</div></div>
                        <div class="col-sm-6"><div class="subheader">Required approval levels</div><div>{{ $requiredLevels }}</div></div>
                    </div>
                </div>
            </div>
            <div class="card"><div class="card-header"><h3 class="card-title">Approval decision history</h3></div><div class="table-responsive"><table class="table table-vcenter table-striped card-table"><thead><tr><th>Level</th><th>Approver</th><th>Decision</th><th>Approved amount</th><th>Date</th><th>Notes</th></tr></thead><tbody>
                @forelse($decisions as $item)<tr><td>{{ $item->approval_level }}</td><td>{{ $item->approver_name ?: 'User #'.$item->approver_user_id }}</td><td><span class="badge {{ $item->decision === 'approved' ? 'bg-green-lt' : ($item->decision === 'rejected' ? 'bg-red-lt' : 'bg-yellow-lt') }}">{{ ucfirst($item->decision) }}</span></td><td>{{ $item->approved_amount === null ? '—' : $record->currency_code.' '.\App\Support\Ui\Money::text($item->approved_amount, 2) }}</td><td>{{ $item->decided_at }}</td><td>{{ $item->notes ?: '—' }}</td></tr>
                @empty<tr><td colspan="6" class="text-center text-secondary py-4">No prior decisions.</td></tr>@endforelse
            </tbody></table></div></div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Decision panel</h3></div>
                <div class="card-body">
                    @if($eligibility['allowed'])
                        @if($eligibility['can_approve'])
                            <div class="alert alert-success">Authorized for approval level {{ $eligibility['level'] }} of {{ $requiredLevels }}. Your maximum configured authority is <strong>{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($eligibility['limit'], 2) }}</strong>. Limits cumulate per client: the client's current exposure is {{ $record->currency_code }} {{ \App\Support\Ui\Money::text($eligibility['exposure'] ?? 0, 2) }}, so you may approve up to <strong>{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($eligibility['headroom'] ?? $eligibility['limit'], 2) }}</strong>.</div>
                        @else
                            <div class="alert alert-warning">You may return or reject at level {{ $eligibility['level'] }}. Approval is blocked: {{ $eligibility['approve_reason'] }}</div>
                        @endif
                        <form method="POST" action="{{ route('approvals.decide', $record->id) }}" id="approvalDecisionForm">
                            @csrf
                            <input type="hidden" name="decision_token" value="{{ $decisionToken }}">
                            <div class="mb-3"><label for="decision" class="form-label required">Decision</label><select class="form-select" id="decision" name="decision" required><option value="">Select decision</option>@if($eligibility['can_approve'])<option value="approved" @selected(old('decision') === 'approved')>Approve</option>@endif<option value="returned" @selected(old('decision') === 'returned')>Return for correction</option><option value="rejected" @selected(old('decision') === 'rejected')>Reject</option></select></div>
                            <div class="mb-3"><label for="approved_amount" class="form-label">Approved amount ({{ $record->currency_code }})</label><input placeholder="e.g. 1500000" type="number" step="0.0001" min="0" class="form-control" id="approved_amount" name="approved_amount" value="{{ old('approved_amount', $record->requested_amount) }}" pattern="[0-9]+(\.[0-9]{1,4})?" maxlength="22"><div class="form-hint">Required for approval; cannot exceed the requested amount, previous stage or your limit.</div></div>
                            <div class="mb-3"><label for="notes" class="form-label">Decision notes</label><textarea id="notes" name="notes" class="form-control" rows="4" maxlength="2000" placeholder="Explain the decision, especially when returning or rejecting">{{ old('notes') }}</textarea></div>
                            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="confirmDecision" required><label class="form-check-label" for="confirmDecision">I have reviewed the application and confirm this decision.</label></div>
                            <button type="submit" class="btn btn-primary w-100" onclick="return confirm('Record this approval decision? This action cannot be edited or deleted.')">Record decision</button>
                        </form>
                    @else
                        <div class="alert alert-warning"><strong>View only.</strong> {{ $eligibility['reason'] }}</div>
                        <p class="text-secondary mb-0">Contact the institution administrator if you believe your role, branch assignment or approval limit should be updated.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
