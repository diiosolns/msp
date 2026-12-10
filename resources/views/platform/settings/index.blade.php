@extends('layouts.platform')
@section('title', 'Platform Settings')
@section('content')
    @include('platform.settings.partials.header', ['title' => 'General Settings', 'description' => 'Manage global configuration values and protected secrets.', 'createRoute' => 'platform.settings.create'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <div class="row row-cards mb-3">
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">Total Settings</div><div class="h1 mb-0">{{ $total }}</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">Protected Secrets</div><div class="h1 mb-0">{{ $secrets }}</div></div></div></div>
        </div>
        <div class="card card-table">
            <div class="card-header"><div class="row g-2 w-100 align-items-center">
                <div class="col"><h3 class="card-title">System Settings</h3></div>
                <div class="col-auto"><form method="GET" action="{{ route('platform.settings') }}" class="d-flex flex-wrap gap-2">
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search key or description..." aria-label="Search settings">
                    <select name="secret" class="form-select w-auto"><option value="">All settings</option><option value="yes" @selected(request('secret') === 'yes')>Secrets</option><option value="no" @selected(request('secret') === 'no')>Non-secret</option></select>
                    <button class="btn btn-primary" type="submit">Filter</button><a href="{{ route('platform.settings') }}" class="btn">Reset</a>
                </form></div>
            </div></div>
            <div class="table-responsive"><table class="table table-vcenter table-selectable card-table">
                <thead><tr><th>Setting Key</th><th>Description</th><th>Classification</th><th>Last Updated</th><th class="w-1">Actions</th></tr></thead>
                <tbody class="table-tbody">
                    @forelse($settings as $setting)
                        <tr>
                            <td><span class="fw-semibold">{{ $setting->key }}</span></td>
                            <td class="text-secondary">{{ $setting->description ?: 'No description provided' }}</td>
                            <td><span class="badge {{ $setting->is_secret ? 'bg-warning-lt' : 'bg-success-lt' }}">{{ $setting->is_secret ? 'Protected' : 'General' }}</span></td>
                            <td>{{ $setting->updated_at ?? '—' }}</td>
                            <td><a href="{{ route('platform.settings.show', $setting->id) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-5">No settings found. Try adjusting your filters.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="card-footer">{{ $settings->links() }}</div>
        </div>
        <p class="text-secondary small mt-3">Protected settings are encrypted at rest and never displayed in this administration interface. Changing a setting does not automatically reload cached application configuration.</p>
    </div></div>
@endsection
