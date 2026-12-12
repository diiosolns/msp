@extends('layouts.app')
@section('title', 'Approval History')
@section('content')
<div class="container-xl py-3">
    @include('approvals.partials.header')
    @include('approvals.partials.filters', ['filterRoute' => route('approvals.history'), 'statusOptions' => ['approved','rejected','returned']])
    <div class="card">
        <div class="card-header"><h3 class="card-title">Approval decisions</h3>@if($canExport)<div class="card-actions"><a href="{{ route('approvals.export', request()->query()) }}" class="btn btn-outline-primary btn-sm">Export authorized CSV</a></div>@endif</div>
        <div class="table-responsive"><table class="table table-vcenter table-striped card-table"><thead><tr><th>Application</th><th>Branch</th><th>Decision</th><th>Level</th><th>Requested</th><th>Approved</th><th>Approver ID</th><th>Decided</th><th></th></tr></thead><tbody>
            @forelse($records as $row)<tr>
                <td><a href="{{ route('approvals.show', $row->application_id) }}">{{ $row->application_number }}</a></td>
                <td>{{ $row->branch_name }}</td><td><span class="badge {{ $row->decision === 'approved' ? 'bg-green-lt' : ($row->decision === 'rejected' ? 'bg-red-lt' : 'bg-yellow-lt') }}">{{ ucfirst($row->decision) }}</span></td>
                <td>{{ $row->approval_level }}</td><td class="text-nowrap">{{ $row->currency_code }} {{ \App\Support\Ui\Money::text($row->requested_amount, 2) }}</td>
                <td class="text-nowrap">{{ $row->approved_amount === null ? '—' : $row->currency_code.' '.\App\Support\Ui\Money::text($row->approved_amount, 2) }}</td>
                <td>{{ $row->approver_user_id }}</td><td class="text-nowrap">{{ $row->decided_at }}</td>
                <td><a class="btn btn-sm btn-outline-primary" href="{{ route('approvals.show', $row->application_id) }}">Details</a></td>
            </tr>@empty<tr><td colspan="9" class="text-center text-secondary py-5">No matching decisions.</td></tr>@endforelse
        </tbody></table></div>
        @if($records->hasPages())<div class="card-footer d-flex justify-content-end">{{ $records->links() }}</div>@endif
    </div>
</div>
@endsection
