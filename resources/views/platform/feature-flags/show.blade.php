@extends('layouts.platform')
@section('title', 'Feature Flag Details')
@section('content')
    @include('platform.settings.partials.header', ['title' => 'Feature Flag Details', 'description' => 'Review and administer this feature flag record.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ $record->code }}</h3><div class="card-actions"><a href="{{ route('platform.feature-flags.edit', $record->id) }}" class="btn btn-primary">Edit</a></div></div>
            <div class="card-body"><dl class="row mb-0"><dt class="col-md-3">Code</dt><dd class="col-md-9">{{ $record->code ?: "—" }}</dd>
<dt class="col-md-3">Name</dt><dd class="col-md-9">{{ $record->name ?: "—" }}</dd>
<dt class="col-md-3">Enabled</dt><dd class="col-md-9">{{ $record->enabled ? "Yes" : "No" }}</dd>
<dt class="col-md-3">Configuration</dt><dd class="col-md-9"><pre class="bg-body-tertiary p-2 rounded"><code>{{ $record->configuration ?: "—" }}</code></pre></dd>
                <dt class="col-md-3">Last Updated</dt><dd class="col-md-9">{{ $record->updated_at ?? '—' }}</dd>
            </dl></div>
        </div>
        <div class="card"><div class="card-body">
            <h3 class="card-title">Delete Feature Flag</h3>
            <p class="text-secondary small">Deletion cannot be undone. Enter the exact code to confirm. Records referenced by dependent modules may require deactivation instead.</p>
            <form method="POST" action="{{ route('platform.feature-flags.destroy', $record->id) }}" class="d-flex flex-wrap gap-2" onsubmit="return confirm('Permanently delete this record?')">
                @csrf @method('DELETE')
                <input type="text" name="confirm" class="form-control" style="max-width:320px" placeholder="Enter exact code" required>
                <button type="submit" class="btn btn-outline-danger">Delete Feature Flag</button>
            </form>
        </div></div>
    </div></div>
@endsection
