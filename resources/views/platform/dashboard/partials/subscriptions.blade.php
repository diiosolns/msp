<div class="card h-100">
    <div class="card-header"><h3 class="card-title">Subscriptions Expiring Within 30 Days</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter table-striped card-table text-nowrap">
            <thead><tr><th>Institution</th><th>Plan</th><th>Status</th><th>End Date</th><th>Currency</th></tr></thead>
            <tbody>
                @forelse($expiringSubscriptions as $subscription)
                    <tr>
                        <td class="fw-medium">{{ $subscription['tenant_name'] }}</td>
                        <td>{{ $subscription['plan'] ?: '—' }}</td>
                        <td><span class="badge bg-yellow-lt">{{ ucfirst($subscription['status']) }}</span></td>
                        <td>{{ $subscription['ends_at'] ? \Illuminate\Support\Carbon::parse($subscription['ends_at'])->format('d M Y') : '—' }}</td>
                        <td>{{ $subscription['currency'] ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">No subscriptions expiring in the next 30 days.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer text-secondary small">Includes active, trialing and past-due subscriptions with a future end date.</div>
</div>
