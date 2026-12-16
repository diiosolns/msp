@extends('layouts.app')
@section('title','Institution Settings')
@section('content')
<div class="page-body"><div class="container-xl">
    <div class="page-header d-print-none mb-3"><h2 class="page-title">Institution settings</h2></div>
    @include('tenants.partials.navigation') @include('tenants.partials.alerts')
    @php $oldSettings = (array) (session()->getOldInput()['settings'] ?? []); @endphp
    <form method="POST" action="{{ route('tenant.settings.update') }}">@csrf @method('PUT')
    @foreach(collect($definitions)->groupBy('category', true) as $category => $settings)
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">{{ ucfirst($category) }}</h3></div><div class="card-body"><div class="row g-3">
        @foreach($settings as $key => $definition)
            @php
                // Setting keys contain dots (scheduler.run_as_user_id), so old('settings.'.$key) would read a nested
                // path and lose what was typed after a refused save (V1-D89). Read the submitted array directly.
                $current = array_key_exists($key, $oldSettings) ? $oldSettings[$key] : ($values[$key] ?? ($definition['default'] ?? null));
                $fieldId = 'setting-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $key));
                $error = $errors->first('settings.'.$key);
            @endphp
            <div class="col-md-6"><label class="form-label" for="{{ $fieldId }}">{{ $definition['label'] }}</label>
            @if($definition['type']==='boolean')<select id="{{ $fieldId }}" class="form-select @if($error) is-invalid @endif" name="settings[{{ $key }}]" @if($error) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @endif><option value="1" @selected($current==1)>Enabled</option><option value="0" @selected($current==0)>Disabled</option></select>
            @else<input id="{{ $fieldId }}" class="form-control @if($error) is-invalid @endif" type="{{ $definition['type']==='integer'?'number':'text' }}" name="settings[{{ $key }}]" value="{{ $current }}" placeholder="{{ $definition['placeholder'] ?? (isset($definition['default']) && $definition['default'] !== '' && $definition['default'] !== null ? 'Default: '.$definition['default'] : ($definition['type']==='integer' ? 'e.g. 30' : 'Leave blank to use the default')) }}" @if($definition['type']==='integer') min="{{ $definition['min'] ?? 0 }}" max="{{ $definition['max'] ?? 3650 }}" @endif @if($error) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @endif>@endif
            @if($error)<div class="invalid-feedback d-block" id="{{ $fieldId }}-error">{{ $error }}</div>@endif
            </div>
        @endforeach
        </div></div></div>
    @endforeach
    <div class="text-end">@if(app(\App\Services\Tenants\TenantManagementAccess::class)->can('settings', 'update'))<button class="btn btn-primary">Save settings</button>@else<span class="text-secondary">Read-only: you may view but not change these settings.</span>@endif</div>
    </form>
</div></div>
@endsection
