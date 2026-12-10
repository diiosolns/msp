@extends('layouts.app')
@section('title','Compliance Monitoring')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><div class="row align-items-center"><div class="col"><h2 class="page-title">Compliance monitoring</h2><div class="text-secondary mt-1">Audit- and security-based monitoring indicators</div></div></div></div>
@include('audit.partials.nav')
<div class="alert alert-info" role="alert">These indicators are derived only from recorded audit and security events. They do not certify compliance with any law, regulation, audit standard, retention policy or control effectiveness. An empty log is not evidence that no incidents occurred.</div>
<div class="row row-cards">
@foreach($indicators as $item)
@php($badge = ['attention'=>'bg-warning-lt','observed'=>'bg-success-lt','no_data'=>'bg-secondary-lt'][$item['status']] ?? 'bg-secondary-lt')
<div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center justify-content-between mb-3"><span class="badge {{ $badge }}">{{ str_replace('_',' ',ucfirst($item['status'])) }}</span><span class="h2 mb-0">{{ number_format($item['count']) }}</span></div><h3 class="card-title">{{ $item['title'] }}</h3><p class="text-secondary">{{ $item['description'] }}</p><a href="{{ route('compliance.show',$item['key']) }}" class="btn btn-outline-primary">View evidence</a></div></div></div>
@endforeach
</div></div></div>
@endsection
