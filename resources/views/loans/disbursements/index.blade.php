@extends('layouts.tenant')
@section('title', 'Loan Disbursements')
@section('content')
<div class="page-body">
    <div class="container-xl">
        <div class="row align-items-center mb-3 g-2">
            <div class="col"><div class="page-pretitle">Loans</div><h2 class="page-title">Disbursement Register</h2></div>
            @if (Route::has('loans.disbursements.create') && app(\App\Support\TenantAccess::class)->canManage('loans.disbursements.create'))
                <div class="col-auto"><a class="btn btn-primary" href="{{ route('loans.disbursements.create') }}"><i class="ti ti-plus me-1"></i> New instruction</a></div>
            @endif
        </div>
        @if (session('success')) <div class="alert alert-success" role="alert">{{ session('success') }}</div> @endif
        @if (session('error')) <div class="alert alert-danger" role="alert">{{ session('error') }}</div> @endif
        <div class="row row-cards mb-3">
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Total instructions</div><div class="h2 mb-0">{{ number_format($summary['total']) }}</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Awaiting approval</div><div class="h2 mb-0">{{ number_format($summary['pending']) }}</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Completed</div><div class="h2 mb-0">{{ number_format($summary['completed']) }}</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Completed value</div>
                @forelse($summary['amounts'] as $total)<div class="fw-bold">{{ $total->currency_code }} {{ \App\Support\Ui\Money::text($total->amount, 2) }}</div>
                @empty <span class="text-secondary">No completed disbursements</span> @endforelse
            </div></div></div>
        </div>
        <div class="card mb-3"><div class="card-body">
            <form method="GET" action="{{ route('loans.disbursements.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4"><label class="form-label">Search</label><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Disbursement no., loan no., reference"></div>
                <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All statuses</option>
                    @foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucwords(str_replace('_',' ', $status)) }}</option>@endforeach
                </select></div>
                <div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">All accessible branches</option>
                    @foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id') === (string)$branch->id)>{{ $branch->name }}</option>@endforeach
                </select></div>
                <div class="col-md-3"><div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline-secondary" href="{{ route('loans.disbursements.index') }}">Reset</a></div></div>
            </form>
        </div></div>
        <div class="card">
            <div class="table-responsive"><table class="table table-vcenter card-table table-hover">
                <thead><tr><th>Instruction</th><th>Loan / Client</th><th>Branch</th><th>Amount</th><th>Payment</th><th>Status</th><th>Created</th><th class="w-1"></th></tr></thead>
                <tbody>
                @forelse($records as $record)
                    @php $color = match($record->status) {'completed'=>'success','approved'=>'azure','pending_approval'=>'warning','failed'=>'danger','cancelled'=>'secondary',default=>'secondary'}; @endphp
                    <tr>
                        <td class="fw-medium">{{ $record->disbursement_number }}</td>
                        <td><a href="{{ route('loans.accounts.show', $record->loan_id) }}">{{ $record->loan?->loan_number ?? '—' }}</a>
                            <div class="small text-secondary">{{ $record->loan?->client?->business_name ?: trim(($record->loan?->client?->first_name ?? '').' '.($record->loan?->client?->last_name ?? '')) ?: '—' }}</div></td>
                        <td>{{ $record->branch?->name ?? '—' }}</td>
                        <td class="text-nowrap">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->amount, 2) }}</td>
                        <td>{{ ucwords(str_replace('_', ' ', $record->payment_method)) }}</td>
                        <td><span class="badge bg-{{ $color }}-lt">{{ ucwords(str_replace('_',' ', $record->status)) }}</span></td>
                        <td class="text-nowrap">{{ $record->created_at?->format('d M Y') }}</td>
                        <td><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.disbursements.show', $record->id) }}">View</a></td>
                    </tr>
                @empty <tr><td colspan="8" class="text-center text-secondary py-5">No disbursement instructions found.</td></tr> @endforelse
                </tbody>
            </table></div>
            @if($records->hasPages())<div class="card-footer">{{ $records->links() }}</div>@endif
        </div>
    </div>
</div>
@endsection
