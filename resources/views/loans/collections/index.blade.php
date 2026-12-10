@extends('layouts.tenant')
@section('title', 'Collection Cases')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Collection Cases</h2><div class="text-secondary mt-1">Track collection cases, officers, actions and promises to pay.</div></div><div class="col-auto ms-auto">@if(Route::has("loans.collections.create"))<a class="btn btn-primary" href="{{ route('loans.collections.create') }}">New Collection Case</a>@endif</div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="card">
        <div class="card-header"><h3 class="card-title">Collection Cases Register</h3></div>
        <form method="GET" action="{{ route('loans.collections.index') }}">
            <div class="card-body border-bottom py-3"><div class="d-flex flex-wrap align-items-center gap-3">
                <div class="text-secondary">Show <select class="form-select form-select-sm d-inline-block mx-2" name="per_page" style="width:90px" onchange="this.form.submit()">@foreach([10,20,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',20)===$n)>{{ $n }}</option>@endforeach</select> entries</div>
                <div class="ms-auto d-flex flex-wrap align-items-center gap-2"><label for="table-search" class="text-secondary">Search:</label><input id="table-search" type="search" class="form-control form-control-sm" name="search" value="{{ request('search') }}" placeholder="Loan / reference" style="width:190px"><select class="form-select form-select-sm w-auto" name="case_status"><option value="">All statuses</option>@foreach(["open","in_progress","closed"] as $status)<option value="{{ $status }}" @selected(request("case_status") === $status)>{{ ucfirst(str_replace("_"," ",$status)) }}</option>@endforeach</select><button class="btn btn-sm btn-primary" type="submit">Filter</button><a class="btn btn-sm" href="{{ route('loans.collections.index') }}">Reset</a></div>
            </div></div>
        </form>
        <div class="table-responsive"><table class="table table-selectable card-table table-vcenter text-nowrap datatable">
            <thead><tr><th class="w-1">No.</th>
                                <th>Case</th>
                                <th>Loan</th>
                                <th>Client</th>
                                <th>Assigned To</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Next Action</th>
                <th class="text-end">Actions</th></tr></thead>
            <tbody>@forelse($records as $record)<tr><td class="text-secondary">{{ $records->firstItem() + $loop->index }}</td>
                                <td><a class="text-reset fw-semibold" href="{{ route('loans.collections.show', $record->id) }}">#{{ $record->id }}</a></td>
                                <td>{{ $record->loan->loan_number ?? "—" }}</td>
                                <td>{{ $record->loan->client->client_number ?? "—" }}</td>
                                <td>{{ $record->assignedTo->email ?? "—" }}</td>
                                <td><span class="badge bg-warning-lt">{{ ucfirst($record->priority) }}</span></td>
                                <td><span class="badge bg-secondary-lt">{{ str_replace("_", " ", ucfirst($record->case_status)) }}</span></td>
                                <td>{{ optional($record->next_action_at)->format("d M Y H:i") ?? "—" }}</td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.collections.show', $record->id) }}">View</a></td></tr>
            @empty<tr><td colspan="9" class="text-center text-secondary py-4">No matching records found.</td></tr>@endforelse</tbody>
        </table></div>
        <div class="card-footer"><div class="row g-2 justify-content-between align-items-center"><div class="col-auto text-secondary">Showing <strong>{{ $records->firstItem() ?? 0 }} to {{ $records->lastItem() ?? 0 }}</strong> of <strong>{{ $records->total() }}</strong> entries</div><div class="col-auto">{{ $records->links() }}</div></div></div>
    </div>
</div></div>
@endsection
