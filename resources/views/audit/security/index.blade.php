@extends('layouts.app')
@section('title','Security Events')
@section('content')
<div class="page-body"><div class="container-xl">
<div class="page-header"><div class="row align-items-center"><div class="col"><h2 class="page-title">Security event logs</h2><div class="text-secondary mt-1">Monitor authentication, authorization and other security events</div></div><div class="col-auto ms-auto"><div class="btn-list"><button type="button" class="btn" data-bs-toggle="modal" data-bs-target="#logFilters">Filters</button>@if(app(\App\Support\TenantAccess::class)->canManage('audit.security.export'))<a class="btn btn-primary" href="{{ route('audit.security.export',request()->query()) }}">Export CSV</a>@endif</div></div></div></div>
@include('audit.partials.nav')
@include('audit.partials.stats')
<div class="card"><div class="card-header"><h3 class="card-title">Security events</h3><div class="card-actions text-secondary">{{ $records->total() }} matching entries</div></div><div class="table-responsive"><table class="table table-vcenter table-striped card-table"><thead><tr><th>Time</th><th>Severity</th><th>Event type</th><th>User</th><th>IP address</th><th></th></tr></thead><tbody>
@forelse($records as $r)
@php($badge = ['critical'=>'bg-danger-lt','high'=>'bg-orange-lt','medium'=>'bg-warning-lt','low'=>'bg-blue-lt','info'=>'bg-secondary-lt'][strtolower($r->severity)] ?? 'bg-secondary-lt')
<tr><td class="text-nowrap">{{ $r->occurred_at }}</td><td><span class="badge {{ $badge }}">{{ strtoupper($r->severity) }}</span></td><td>{{ $r->event_type }}</td><td>{{ $r->user_id ?? 'Unknown' }}</td><td>{{ $r->ip_address ?? '—' }}</td><td><a href="{{ route('audit.security.show',$r->id) }}" class="btn btn-sm">Inspect</a></td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary py-5">No security events match your filters.</td></tr>@endforelse
</tbody></table></div><div class="card-footer">{{ $records->links() }}</div></div>
</div></div>
@include('audit.partials.filters',['type'=>'security'])
@endsection
