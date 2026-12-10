@extends('layouts.app')
@section('title',$indicator['title'])
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><div class="row align-items-center"><div class="col"><h2 class="page-title">{{ $indicator['title'] }}</h2><div class="text-secondary mt-1">{{ $indicator['description'] }}</div></div><div class="col-auto ms-auto"><a href="{{ route('compliance.index') }}" class="btn">Back to monitoring</a></div></div></div>
@include('audit.partials.nav')
<div class="alert alert-info" role="alert">Monitoring window: last {{ $days }} days. Evidence is limited to the latest 50 matching records. Indicator status: {{ str_replace('_',' ', $indicator['status']) }}. This is not a regulatory compliance determination.</div>
<div class="card"><div class="card-header"><h3 class="card-title">Supporting records</h3><div class="card-actions text-secondary">{{ number_format($indicator['count']) }} records in indicator</div></div>
<div class="table-responsive"><table class="table table-vcenter card-table table-striped"><thead><tr><th>ID</th><th>Occurred at</th><th>Event</th><th>Details</th><th></th></tr></thead><tbody>
@forelse($records as $r)
<tr><td>{{ $r->id }}</td><td>{{ $r->occurred_at }}</td><td>{{ $indicator['source']==='security' ? $r->event_type : $r->action }}</td><td class="text-secondary">{{ $indicator['source']==='security' ? strtoupper($r->severity) : class_basename($r->entity_type) }}</td><td><a class="btn btn-sm" href="{{ $indicator['source']==='security' ? route('audit.security.show',$r->id) : route('audit.show',$r->id) }}">Inspect</a></td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-5">No evidence records for this indicator in the monitoring window.</td></tr>@endforelse
</tbody></table></div></div></div></div>
@endsection
