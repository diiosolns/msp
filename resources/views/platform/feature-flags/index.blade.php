@extends('layouts.platform')
@section('title', 'Feature Flags')
@section('content')
    @include('platform.settings.partials.header', ['title' => 'Feature Flags', 'description' => 'Manage globally available features used by subscription plan entitlements.', 'createRoute' => 'platform.feature-flags.create'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <div class="row row-cards mb-3">
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">Total Feature Flags</div><div class="h1 mb-0">{{ $stats['total'] }}</div></div></div></div>

        </div>
        <div class="card card-table">
            <div class="card-header"><div class="row g-2 w-100 align-items-center">
                <div class="col"><h3 class="card-title">Feature Flags List</h3></div>
                <div class="col-auto"><form method="GET" action="{{ route('platform.feature-flags.index') }}" class="d-flex flex-wrap gap-2">
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search feature code or name..." aria-label="Search Feature Flags">
                    <select name="status" class="form-select w-auto"><option value="">All statuses</option><option value="enabled" @selected(request('status') === 'enabled')>Enabled</option><option value="disabled" @selected(request('status') === 'disabled')>Disabled</option></select>
                    <button type="submit" class="btn btn-primary">Filter</button><a href="{{ route('platform.feature-flags.index') }}" class="btn">Reset</a>
                </form></div>
            </div></div>
            <div class="table-responsive"><table class="table table-vcenter table-selectable card-table">
                <thead><tr><th>Code</th><th>Name</th><th>Status</th><th>Configuration</th><th class="w-1">Actions</th></tr></thead>
                <tbody class="table-tbody">
                    @forelse($records as $record)
                        <tr><td><strong>{{ $record->code }}</strong></td><td>{{ $record->name }}</td><td><span class="badge {{ $record->enabled ? 'bg-success-lt' : 'bg-secondary-lt' }}">{{ $record->enabled ? 'Enabled' : 'Disabled' }}</span></td><td>{{ $record->configuration ? 'Configured' : 'Default' }}</td><td><a href="{{ route('platform.feature-flags.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a></td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-5">No records found. Try adjusting the filters or add a new record.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="card-footer">{{ $records->links() }}</div>
        </div>
    </div></div>
@endsection
