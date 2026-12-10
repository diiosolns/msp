@extends('layouts.app')
@section('title','Subscription')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><h2 class="page-title">Subscription history</h2><div class="text-secondary mt-1">Institution plans and billing periods</div></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<div class="card"><div class="table-responsive"><table class="table table-vcenter card-table table-striped"><thead><tr><th>Subscription</th><th>Plan</th><th>Status</th><th>Starts</th><th>Ends</th><th></th></tr></thead><tbody>@forelse($subscriptions as $row)<tr><td><a href="{{ route('tenant.subscription.show',$row->id) }}">#{{ $row->id }}</a></td><td>{{ $row->plan?->name ?: '—' }}</td><td><span class="badge bg-blue-lt">{{ $row->status }}</span></td><td>{{ $row->starts_at?->format('Y-m-d') ?: '—' }}</td><td>{{ $row->ends_at?->format('Y-m-d') ?: '—' }}</td><td><a class="btn btn-sm" href="{{ route('tenant.subscription.show',$row->id) }}">View</a></td></tr>@empty<tr><td colspan="6" class="text-center text-secondary py-4">No subscription history available.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{ $subscriptions->links() }}</div></div>
</div></div>
@endsection
