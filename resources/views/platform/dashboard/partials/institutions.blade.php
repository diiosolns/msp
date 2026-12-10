<div class="card h-100">
    <div class="card-header"><h3 class="card-title">Recently Registered Institutions</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter table-striped card-table text-nowrap">
            <thead><tr><th>Institution</th><th>Type</th><th>Status</th><th>Registered</th><th class="w-1">ID</th></tr></thead>
            <tbody>
                @forelse($recentTenants as $tenant)
                    <tr>
                        <td><div class="fw-medium">{{ $tenant['name'] ?: 'Unnamed institution' }}</div><div class="small text-secondary">{{ $tenant['code'] ?: '—' }}</div></td>
                        <td>{{ $tenant['type'] ?: '—' }}</td>
                        <td><span class="badge bg-{{ $tenant['status'] === 'active' ? 'green' : ($tenant['status'] === 'suspended' ? 'red' : 'yellow') }}-lt">{{ ucfirst($tenant['status'] ?: 'unknown') }}</span></td>
                        <td>{{ $tenant['created_at'] ? \Illuminate\Support\Carbon::parse($tenant['created_at'])->format('d M Y') : '—' }}</td>
                        <td class="text-secondary">#{{ $tenant['id'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">No institution records available.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
