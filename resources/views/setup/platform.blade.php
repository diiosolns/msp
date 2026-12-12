@extends('layouts.app')
@section('title','Platform Setup')
@section('content')
<div class="page-body"><div class="container-xl">
<div class="page-header mb-3"><h2 class="page-title">Platform setup</h2>
<div class="text-secondary">Follow these steps to get the platform ready to register and serve institutions. Each step is ticked automatically once it is in place.</div></div>
@include('setup.partials.checklist', ['tenantId' => null])
<div class="card mt-3"><div class="card-header"><h3 class="card-title">Institution setup progress</h3></div>
<div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Institution</th><th>Status</th><th>Progress</th><th>Next step</th><th></th></tr></thead><tbody>
@forelse($tenants as $t)
@php $p = $progress[$t->id]; @endphp
<tr><td>{{ $t->legal_name }} <span class="text-secondary">{{ $t->code }}</span></td><td>{{ ucfirst($t->status) }}</td>
<td style="min-width:10rem"><div class="d-flex align-items-center"><span class="me-2">{{ $p['percentage'] }}%</span><div class="progress progress-sm flex-fill"><div class="progress-bar {{ $p['percentage'] === 100 ? 'bg-success' : '' }}" style="width: {{ $p['percentage'] }}%"></div></div></div></td>
<td>{{ $p['next']['title'] ?? 'Complete' }}</td><td><a class="btn btn-sm" href="{{ route('platform.tenants.setup', $t->id) }}">Setup guide</a></td></tr>
@empty
<tr><td colspan="5" class="text-secondary text-center py-4">No institution is registered yet.</td></tr>
@endforelse
</tbody></table></div></div>
</div></div>
@endsection
