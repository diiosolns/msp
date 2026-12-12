@extends('layouts.tenant')
@section('title', 'Loan Approval History')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Loans / Approval Management</div><h2 class="page-title">Approval History</h2><div class="text-secondary mt-1">Immutable decision records and the officers who made them.</div></div>
    <div class="col-auto ms-auto"><a href="{{ route('loans.approvals.index') }}" class="btn btn-outline-primary"><i class="ti ti-arrow-left me-1"></i> Approval Queue</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('loans.approvals.history') }}" class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label">Application Number</label><input name="search" value="{{ request('search') }}" class="form-control" placeholder="LA-00000123"></div>
        <div class="col-md-3"><label class="form-label">Decision</label><select name="decision" class="form-select"><option value="">All decisions</option>@foreach(['approved','returned','rejected'] as $decision)<option value="{{ $decision }}" @selected(request('decision') === $decision)>{{ ucfirst($decision) }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">All accessible branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id') === (string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill">Filter</button><a href="{{ route('loans.approvals.history') }}" class="btn btn-outline-secondary">Reset</a></div>
    </form></div></div>
    <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table table-hover">
        <thead><tr><th>Application</th><th>Client</th><th>Level</th><th>Decision</th><th>Approver</th><th class="text-end">Approved Amount</th><th>Decision Date</th><th class="text-end">Action</th></tr></thead>
        <tbody>@forelse($records as $record)
            <tr><td><a href="{{ route('loans.approvals.show', $record->id) }}" class="fw-semibold">{{ $record->application?->application_number ?? '—' }}</a></td>
                <td>{{ $record->application?->client?->business_name ?: trim(($record->application?->client?->first_name ?? '') . ' ' . ($record->application?->client?->last_name ?? '')) }}</td>
                <td>{{ $record->approval_level }}</td>
                <td><span class="badge {{ $record->decision === 'approved' ? 'bg-green-lt' : ($record->decision === 'rejected' ? 'bg-red-lt' : 'bg-yellow-lt') }}">{{ ucfirst($record->decision) }}</span></td>
                <td>{{ $record->approverUser?->name ?? '—' }}</td>
                <td class="text-end text-nowrap">{{ $record->approved_amount === null ? '—' : (($record->application?->loanProduct?->currency_code ?? '') . ' ' . \App\Support\Ui\Money::text($record->approved_amount, 2)) }}</td>
                <td class="text-nowrap">{{ $record->decided_at?->format('d M Y H:i') ?? '—' }}</td>
                <td class="text-end"><a href="{{ route('loans.approvals.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a></td></tr>
        @empty<tr><td colspan="8" class="text-center text-secondary py-5">No approval decisions found.</td></tr>@endforelse</tbody>
    </table></div><div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2"><span class="text-secondary small">{{ $records->total() }} decision(s)</span>{{ $records->links() }}</div></div>
</div></div>
@endsection
