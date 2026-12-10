
@extends('layouts.platform')

@section('title', 'Integration Monitoring')

@section('content')
    @include('platform.monitoring.partials.header', [
        'title' => 'Integration Monitoring',
        'description' => 'Monitor tenant integration configuration status and last recorded synchronization.'
    ])

    <div class="page-body">
        <div class="container-xl">
            @include('platform.monitoring.partials.navigation')
            @include('platform.monitoring.partials.alerts')

            <!-- Summary Cards -->
            <div class="row row-cards mb-3">
                @foreach($summary as $label => $value)
                    <div class="col-md-3">
                        <div class="card">
                            <div class="card-body">
                                <div class="text-secondary text-uppercase">
                                    {{ ucfirst($label) }}
                                </div>
                                <div class="h1 mb-0">{{ $value }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Tenant Integrations -->
            <div class="card">
                <div class="card-header">
                    <div class="row g-2 w-100 align-items-center">
                        <div class="col-md-12">
                            <h3 class="card-title">Tenant Integrations</h3>
                        </div>

                        <div class="col-auto">
                            <form method="GET" class="d-flex gap-2">
                                <input
                                    type="search"
                                    name="search"
                                    class="form-control"
                                    placeholder="Provider, tenant, name..."
                                    value="{{ request('search') }}"
                                >

                                <select name="status" class="form-select">
                                    <option value="">All statuses</option>
                                    @foreach(['active', 'disabled', 'pending', 'error'] as $status)
                                        <option value="{{ $status }}" @selected(request('status') === $status)>
                                            {{ ucfirst($status) }}
                                        </option>
                                    @endforeach
                                </select>

                                <select name="type" class="form-select">
                                    <option value="">All types</option>
                                    @foreach($types as $type)
                                        <option value="{{ $type }}" @selected(request('type') === $type)>
                                            {{ $type }}
                                        </option>
                                    @endforeach
                                </select>

                                <button type="submit" class="btn btn-primary">
                                    Filter
                                </button>

                                <a href="{{ route('platform.monitoring.integrations') }}" class="btn">
                                    Reset
                                </a>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Integrations Table -->
                <div class="table-responsive">
                    <table class="table table-vcenter table-striped card-table">
                        <thead>
                            <tr>
                                <th>Institution</th>
                                <th>Provider</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Last Sync</th>
                                <th class="w-1">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($integrations as $integration)
                                <tr>
                                    <td>
                                        {{ $integration->legal_name ?? 'Tenant #'.$integration->tenant_id }}
                                    </td>
                                    <td>
                                        <strong>
                                            {{ $integration->display_name ?: $integration->provider }}
                                        </strong>
                                        <div class="text-secondary small">
                                            {{ $integration->provider }}
                                        </div>
                                    </td>
                                    <td>{{ $integration->integration_type }}</td>
                                    <td>
                                        <span class="badge {{ $integration->status === 'active' ? 'bg-success-lt' : ($integration->status === 'error' ? 'bg-danger-lt' : 'bg-warning-lt') }}">
                                            {{ ucfirst($integration->status) }}
                                        </span>
                                    </td>
                                    <td>
                                        {{ $integration->last_synced_at ?? 'Never recorded' }}
                                    </td>
                                    <td>
                                        <a
                                            href="{{ route('platform.monitoring.integrations.show', $integration->id) }}"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            View
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-5">
                                        No integrations match your filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="card-footer">
                    {{ $integrations->links() }}
                </div>
            </div>

            <!-- Information Note -->
            <p class="text-secondary small mt-3">
                A configured status is not a live connectivity test.
                Stale counts exclude integrations that have never synchronized.
            </p>
        </div>
    </div>
@endsection
