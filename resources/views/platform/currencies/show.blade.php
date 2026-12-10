@extends('layouts.platform')
@section('title', 'Currency Details')
@section('content')
    @include('platform.settings.partials.header', ['title' => 'Currency Details', 'description' => 'Review and administer this currency record.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ $record->code }}</h3><div class="card-actions"><a href="{{ route('platform.currencies.edit', $record->id) }}" class="btn btn-primary">Edit</a></div></div>
            <div class="card-body"><dl class="row mb-0"><dt class="col-md-3">Code</dt><dd class="col-md-9">{{ $record->code ?: "—" }}</dd>
<dt class="col-md-3">Name</dt><dd class="col-md-9">{{ $record->name ?: "—" }}</dd>
<dt class="col-md-3">Symbol</dt><dd class="col-md-9">{{ $record->symbol ?: "—" }}</dd>
<dt class="col-md-3">Decimal Places</dt><dd class="col-md-9">{{ $record->decimal_places ?: "—" }}</dd>
<dt class="col-md-3">Active</dt><dd class="col-md-9">{{ $record->active ? "Yes" : "No" }}</dd>
                <dt class="col-md-3">Last Updated</dt><dd class="col-md-9">{{ $record->updated_at ?? '—' }}</dd>
            </dl></div>
        </div>
        <div class="card"><div class="card-body">
            <h3 class="card-title">Delete Currency</h3>
            <p class="text-secondary small">Deletion cannot be undone. Enter the exact code to confirm. Records referenced by dependent modules may require deactivation instead.</p>
            <form method="POST" action="{{ route('platform.currencies.destroy', $record->id) }}" class="d-flex flex-wrap gap-2" onsubmit="return confirm('Permanently delete this record?')">
                @csrf @method('DELETE')
                <input type="text" name="confirm" class="form-control" style="max-width:320px" placeholder="Enter exact code" required>
                <button type="submit" class="btn btn-outline-danger">Delete Currency</button>
            </form>
        </div></div>
    </div></div>
@endsection
