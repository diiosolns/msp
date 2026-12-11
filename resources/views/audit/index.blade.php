@extends('layouts.app')
@section('title','Audit Logs')
@section('content')
<div class="page-body"><div class="container-xl">
    <div class="page-header"><div class="row align-items-center"><div class="col"><h2 class="page-title">Audit logs</h2><div class="text-secondary mt-1">Immutable-by-policy activity history for this institution</div></div>
    <div class="col-auto ms-auto"><div class="btn-list"><button class="btn" type="button" data-bs-toggle="modal" data-bs-target="#logFilters">Filters</button>@if(app(\App\Support\TenantAccess::class)->canManage('audit.export'))<a class="btn btn-primary" href="{{ route('audit.export', request()->query()) }}">Export CSV</a>@endif</div></div></div></div>
    @include('audit.partials.nav')
    @include('audit.partials.stats')
    <div class="card"><div class="card-header"><h3 class="card-title">Activity log</h3><div class="card-actions text-secondary">{{ $records->total() }} matching entries</div></div>
    <div class="table-responsive"><table class="table table-vcenter table-striped card-table"><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Entity</th><th>IP address</th><th>Correlation</th><th></th></tr></thead><tbody>
    @forelse($records as $r)
        <tr><td class="text-nowrap">{{ $r->occurred_at }}</td><td>{{ $r->actor_user_id ?? 'System' }}</td><td><span class="badge bg-blue-lt">{{ $r->action }}</span></td><td><div class="text-truncate" style="max-width:240px" title="{{ $r->entity_type }}">{{ class_basename($r->entity_type) }}</div><div class="text-secondary small">{{ $r->entity_id ?? '—' }}</div></td><td>{{ $r->ip_address ?? '—' }}</td><td><code title="{{ $r->correlation_id }}">{{ \Illuminate\Support\Str::limit($r->correlation_id ?? '—', 14) }}</code></td><td><a class="btn btn-sm" href="{{ route('audit.show',$r->id) }}">Inspect</a></td></tr>
    @empty<tr><td colspan="7" class="text-center text-secondary py-5">No audit records match your filters.</td></tr>@endforelse
    </tbody></table></div><div class="card-footer">{{ $records->links() }}</div></div>
</div></div>
@include('audit.partials.filters',['type'=>'audit'])
@endsection
