@extends('layouts.tenant')
@section('title', 'Loan Repayments')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2">
    <div class="col"><div class="page-pretitle">Loans / Collections</div><h2 class="page-title">Loan Repayments</h2><div class="text-secondary mt-1">Repayment register, settlement and accounting status.</div></div>
    <div class="col-auto ms-auto">@if(Route::has('loans.repayments.create'))<a class="btn btn-primary" href="{{ route('loans.repayments.create') }}"><i class="ti ti-plus me-1"></i>New repayment</a>@endif</div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="row row-cards mb-3">
        <div class="col-sm-6 col-lg-3"><div class="card card-body"><div class="text-secondary">Matching records</div><div class="h1 mb-0">{{ number_format($summary['total']) }}</div></div></div>
        <div class="col-sm-6 col-lg-3"><div class="card card-body"><div class="text-secondary">Pending</div><div class="h1 mb-0">{{ number_format($summary['pending']) }}</div></div></div>
        <div class="col-sm-6 col-lg-3"><div class="card card-body"><div class="text-secondary">Posted</div><div class="h1 mb-0">{{ number_format($summary['posted']) }}</div></div></div>
        <div class="col-sm-6 col-lg-3"><div class="card card-body"><div class="text-secondary">Posted receipts by currency</div>@forelse($summary['amounts'] as $row)<div class="fw-bold">{{ $row->currency_code }} {{ \App\Support\Ui\Money::text($row->total_amount, 2) }}</div>@empty<div>—</div>@endforelse</div></div>
    </div>
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('loans.repayments.index') }}" class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label">Receipt / Loan Number</label><input type="search" name="search" class="form-control" value="{{ request('search') }}" maxlength="120"></div>
        <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All statuses</option>@foreach(['pending','posted','reversed','reversal'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id')===(string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">From</label><input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}"></div>
        <div class="col-md-2"><label class="form-label">To</label><input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}"></div>
        <div class="col-md-1 d-flex gap-1"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline-secondary" href="{{ route('loans.repayments.index') }}" title="Clear filters"><i class="ti ti-x"></i></a></div>
    </form></div></div>
    <div class="card"><div class="card-header"><h3 class="card-title">Repayment Register</h3><div class="card-actions text-secondary">{{ number_format($records->total()) }} records</div></div>
        <div class="table-responsive"><table class="table table-vcenter table-hover card-table"><thead><tr><th>Receipt</th><th>Loan</th><th>Client</th><th>Received</th><th>Method</th><th class="text-end">Amount</th><th>Status</th><th class="text-end">Action</th></tr></thead><tbody>
        @forelse($records as $record)
        @php($client = $record->loan?->client)
        <tr><td><a class="fw-semibold" href="{{ route('loans.repayments.show', $record->id) }}">{{ $record->receipt_number }}</a></td>
        <td>{{ $record->loan?->loan_number ?? '—' }}</td><td>{{ $client?->business_name ?: trim(($client?->first_name ?? '').' '.($client?->last_name ?? '')) ?: '—' }}</td>
        <td class="text-nowrap">{{ $record->received_at?->format('d M Y H:i') ?? '—' }}</td><td>{{ ucwords(str_replace('_',' ',$record->payment_method)) }}</td>
        <td class="text-end text-nowrap">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->amount, 4) }}</td>
        <td><span class="badge {{ $record->status==='posted' ? 'bg-green-lt' : ($record->status==='pending' ? 'bg-yellow-lt' : 'bg-secondary-lt') }}">{{ ucfirst($record->status) }}</span></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.repayments.show', $record->id) }}">View</a></td></tr>
        @empty<tr><td colspan="8" class="text-center text-secondary py-5">No repayments match your filters.</td></tr>@endforelse
        </tbody></table></div><div class="card-footer">{{ $records->links() }}</div>
    </div>
</div></div>
@endsection
