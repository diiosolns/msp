@extends('layouts.tenant')
@section('title', 'Repayment Allocations')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="page-pretitle">Loans / Collections</div><h2 class="page-title">Repayment Allocations</h2><div class="text-secondary mt-1">Read-only allocation audit trail for posted and reversed repayments.</div></div></div>
<div class="page-body"><div class="container-xl">
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('loans.allocations.index') }}" class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label">Repayment</label><x-ui.select name="repayment_id" id="filter-repayment" :options="$repaymentOptions ?? []" :value="request('repayment_id')" placeholder="All repayments" searchable /></div>
        <div class="col-md-3"><label class="form-label">Loan</label><x-ui.select name="loan_id" id="filter-loan" :options="$loanOptions ?? []" :value="request('loan_id')" placeholder="All loans" searchable /></div>
        <div class="col-md-3"><label class="form-label">Component</label><select name="component" class="form-select"><option value="">All components</option>@foreach(['penalty','fees','interest','principal'] as $component)<option value="{{ $component }}" @selected(request('component')===$component)>{{ ucfirst($component) }}</option>@endforeach</select></div>
        <div class="col-md-3 d-flex gap-2"><button type="submit" class="btn btn-primary">Filter</button><a href="{{ route('loans.allocations.index') }}" class="btn btn-outline-secondary">Reset</a></div>
    </form></div></div>
    <div class="card"><div class="card-header"><h3 class="card-title">Allocation Register</h3><div class="card-actions text-secondary">{{ number_format($records->total()) }} records</div></div><div class="table-responsive"><table class="table table-vcenter table-hover card-table"><thead><tr><th>Receipt</th><th>Loan</th><th>Installment</th><th>Component</th><th>Order</th><th class="text-end">Amount</th><th class="text-end">Action</th></tr></thead><tbody>
        @forelse($records as $record)<tr><td>{{ $record->repayment?->receipt_number ?? '—' }}</td><td>{{ $record->repayment?->loan?->loan_number ?? '—' }}</td><td>{{ $record->schedule?->installment_number ?? '—' }}</td><td>{{ ucfirst($record->component) }}</td><td>{{ $record->allocation_order }}</td><td class="text-end">{{ $record->repayment?->currency_code }} {{ \App\Support\Ui\Money::text($record->amount, 4) }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.allocations.show',$record->id) }}">View</a></td></tr>
        @empty<tr><td colspan="7" class="text-center text-secondary py-5">No allocations found.</td></tr>@endforelse
    </tbody></table></div><div class="card-footer">{{ $records->links() }}</div></div>
</div></div>
@endsection
