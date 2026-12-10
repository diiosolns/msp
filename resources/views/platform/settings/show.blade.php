@extends('layouts.platform')
@section('title', 'Setting Details')
@section('content')
    @include('platform.settings.partials.header', ['title' => 'Setting Details', 'description' => 'Review the setting without exposing protected secrets.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ $setting->key }}</h3><div class="card-actions"><a href="{{ route('platform.settings.edit', $setting->id) }}" class="btn btn-primary">Edit</a></div></div>
            <div class="card-body"><dl class="row mb-0">
                <dt class="col-md-3">Key</dt><dd class="col-md-9">{{ $setting->key }}</dd>
                <dt class="col-md-3">Description</dt><dd class="col-md-9">{{ $setting->description ?: '—' }}</dd>
                <dt class="col-md-3">Classification</dt><dd class="col-md-9">{{ $setting->is_secret ? 'Protected secret' : 'General setting' }}</dd>
                <dt class="col-md-3">Value</dt><dd class="col-md-9">
                    @if($setting->is_secret)
                        <span class="text-secondary">Encrypted and hidden. Edit this setting to rotate the value.</span>
                    @else
                        <pre class="bg-body-tertiary p-3 rounded mb-0"><code>{{ $setting->value ?? 'null' }}</code></pre>
                    @endif
                </dd>
                <dt class="col-md-3">Updated</dt><dd class="col-md-9">{{ $setting->updated_at ?? '—' }}</dd>
            </dl></div>
        </div>
        <div class="card"><div class="card-body">
            <h3 class="card-title">Delete Setting</h3>
            <p class="text-secondary small">Deletion may affect application functionality. Type the exact setting key to confirm.</p>
            <form method="POST" action="{{ route('platform.settings.destroy', $setting->id) }}" onsubmit="return confirm('Permanently delete this setting?')" class="d-flex flex-wrap gap-2">
                @csrf @method('DELETE')
                <input type="text" name="confirm_key" class="form-control" style="max-width:320px" placeholder="Enter exact key" required>
                <button type="submit" class="btn btn-outline-danger">Delete Setting</button>
            </form>
        </div></div>
    </div></div>
@endsection
