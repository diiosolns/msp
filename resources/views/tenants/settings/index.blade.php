@extends('layouts.app')
@section('title','Institution Settings')
@section('content')
<div class="page-body"><div class="container-xl">
    <div class="page-header d-print-none mb-3"><h2 class="page-title">Institution settings</h2></div>
    @include('tenants.partials.navigation') @include('tenants.partials.alerts')
    <form method="POST" action="{{ route('tenant.settings.update') }}">@csrf @method('PUT')
    @foreach(collect($definitions)->groupBy('category', true) as $category => $settings)
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">{{ ucfirst($category) }}</h3></div><div class="card-body"><div class="row g-3">
        @foreach($settings as $key => $definition)
            <div class="col-md-6"><label class="form-label">{{ $definition['label'] }}</label>
            @if($definition['type']==='boolean')<select class="form-select" name="settings[{{ $key }}]"><option value="1" @selected(old('settings.'.$key,($values[$key] ?? ($definition['default'] ?? null)))==1)>Enabled</option><option value="0" @selected(old('settings.'.$key,($values[$key] ?? ($definition['default'] ?? null)))==0)>Disabled</option></select>
            @else<input class="form-control" type="{{ $definition['type']==='integer'?'number':'text' }}" name="settings[{{ $key }}]" value="{{ old('settings.'.$key,($values[$key] ?? ($definition['default'] ?? null))) }}" {{ $definition['type']==='integer'?'min=0 max=3650':'' }}>@endif
            </div>
        @endforeach
        </div></div></div>
    @endforeach
    <div class="text-end">@if(app(\App\Services\Tenants\TenantManagementAccess::class)->can('settings', 'update'))<button class="btn btn-primary">Save settings</button>@else<span class="text-secondary">Read-only: you may view but not change these settings.</span>@endif</div>
    </form>
</div></div>
@endsection
