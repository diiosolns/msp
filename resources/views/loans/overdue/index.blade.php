@extends('layouts.tenant')
@section('title', 'Overdue Loans')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Overdue Loans</h2><div class="text-secondary mt-1">Loans with unpaid installments past their due dates.</div></div><div class="col-auto ms-auto">@if(app(\App\Support\TenantAccess::class)->canManage('loans.collections.manage'))<form method="POST" action="{{ route('loans.overdue.refresh') }}">@csrf<button class="btn btn-outline-primary">Recompute days past due</button></form>@endif</div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="card">
        <div class="card-header"><h3 class="card-title">Overdue Loans Register</h3></div>
        <form method="GET" action="{{ route('loans.overdue.index') }}">
            <div class="card-body border-bottom py-3"><div class="d-flex flex-wrap align-items-center gap-3">
                <div class="text-secondary">Show <select class="form-select form-select-sm d-inline-block mx-2" name="per_page" style="width:90px" onchange="this.form.submit()">@foreach([10,20,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',20)===$n)>{{ $n }}</option>@endforeach</select> entries</div>
                <div class="ms-auto d-flex flex-wrap align-items-center gap-2"><label for="table-search" class="text-secondary">Search:</label><input id="table-search" type="search" class="form-control form-control-sm" name="search" value="{{ request('search') }}" placeholder="Loan / reference" style="width:190px"><input type="number" class="form-control form-control-sm" name="min_days" min="0" placeholder="Minimum DPD" value="{{ request('min_days') }}" style="max-width:130px"><button class="btn btn-sm btn-primary" type="submit">Filter</button><a class="btn btn-sm" href="{{ route('loans.overdue.index') }}">Reset</a></div>
            </div></div>
        </form>
        <div class="table-responsive"><table class="table table-selectable card-table table-vcenter text-nowrap datatable">
            <thead><tr><th class="w-1">No.</th>
                                <th>Loan</th>
                                <th>Client</th>
                                <th>Branch</th>
                                <th>Days Past Due</th>
                                <th>Principal Outstanding</th>
                                <th>Total Outstanding</th>
                                <th>Currency</th>
                <th class="text-end">Actions</th></tr></thead>
            <tbody>@forelse($records as $record)<tr><td class="text-secondary">{{ $records->firstItem() + $loop->index }}</td>
                                <td><a href="{{ route('loans.overdue.show', $record->id) }}" class="text-reset fw-semibold">{{ $record->loan_number }}</a></td>
                                <td>{{ $record->client->client_number ?? "—" }}</td>
                                <td>{{ $record->branch->name ?? "—" }}</td>
                                <td><span class="badge bg-danger-lt">{{ $record->days_past_due }}</span></td>
                                <td>{{ \App\Support\Ui\Money::text($record->principal_outstanding, 2) }}</td>
                                <td>{{ \App\Support\Ui\Money::text(\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::add($record->principal_outstanding, $record->interest_outstanding, $record->fees_outstanding, $record->penalty_outstanding)), 2) }}</td>
                                <td>{{ $record->currency_code }}</td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.overdue.show', $record->id) }}">View</a></td></tr>
            @empty<tr><td colspan="9" class="text-center text-secondary py-4">No matching records found.</td></tr>@endforelse</tbody>
        </table></div>
        <div class="card-footer"><div class="row g-2 justify-content-between align-items-center"><div class="col-auto text-secondary">Showing <strong>{{ $records->firstItem() ?? 0 }} to {{ $records->lastItem() ?? 0 }}</strong> of <strong>{{ $records->total() }}</strong> entries</div><div class="col-auto">{{ $records->links() }}</div></div></div>
    </div>
</div></div>
@endsection
