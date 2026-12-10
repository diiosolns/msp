@extends('layouts.tenant')
@section('title','Notifications')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Microfinance Management</div><h2 class="page-title">Notifications</h2></div><div class="col-auto ms-auto"><div class="btn-list"><a href="{{ url('/notifications/create') }}" class="btn btn-primary">Add New</a></div></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="card">
<div class="card-header"><div class="row g-2 w-100"><div class="col"><input type="search" class="form-control" placeholder="Search..."></div><div class="col-auto"><button class="btn">Filter</button></div></div></div>
<div class="table-responsive"><table class="table table-vcenter card-table table-striped"><thead><tr><th>Subject</th><th>Channel</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse(${var} ?? [] as $record)<tr><td>{{ $record->subject ?? '—' }}</td><td>{{ $record->channel ?? '—' }}</td><td><span class="badge bg-green-lt">{{ ucfirst($record->status ?? 'active') }}</span></td><td><a href="#" class="btn btn-sm btn-outline-primary">View</a></td></tr>
@empty<tr><td colspan="4" class="text-center text-secondary py-5">No records found.</td></tr>@endforelse
</tbody></table></div></div></div></div>
@endsection
