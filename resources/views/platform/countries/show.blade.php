@extends('layouts.platform')
@section('title', 'Country Details')
@section('content')
    @include('platform.settings.partials.header', ['title' => 'Country Details', 'description' => 'Review and administer this country record.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ $record->iso2 }}</h3><div class="card-actions"><a href="{{ route('platform.countries.edit', $record->id) }}" class="btn btn-primary">Edit</a></div></div>
            <div class="card-body"><dl class="row mb-0"><dt class="col-md-3">ISO 2</dt><dd class="col-md-9">{{ $record->iso2 ?: "—" }}</dd>
<dt class="col-md-3">ISO 3</dt><dd class="col-md-9">{{ $record->iso3 ?: "—" }}</dd>
<dt class="col-md-3">Name</dt><dd class="col-md-9">{{ $record->name ?: "—" }}</dd>
<dt class="col-md-3">Dial Code</dt><dd class="col-md-9">{{ $record->dial_code ?: "—" }}</dd>
                <dt class="col-md-3">Last Updated</dt><dd class="col-md-9">{{ $record->updated_at ?? '—' }}</dd>
            </dl></div>
        </div>
        <div class="card"><div class="card-body">
            <h3 class="card-title">Delete Country</h3>
            <p class="text-secondary small">Deletion cannot be undone. Enter the exact iso2 to confirm. Records referenced by dependent modules may require deactivation instead.</p>
            <form method="POST" action="{{ route('platform.countries.destroy', $record->id) }}" class="d-flex flex-wrap gap-2" onsubmit="return confirm('Permanently delete this record?')">
                @csrf @method('DELETE')
                <input type="text" name="confirm" class="form-control" style="max-width:320px" placeholder="Enter exact iso2" required>
                <button type="submit" class="btn btn-outline-danger">Delete Country</button>
            </form>
        </div></div>
    </div></div>
@endsection
