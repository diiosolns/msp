<div class="card h-100">
    <div class="card-header"><h3 class="card-title">Recent Platform Activity</h3></div>
    <div class="list-group list-group-flush">
        @forelse($recentActivity as $activity)
            <div class="list-group-item">
                <div class="d-flex justify-content-between gap-2">
                    <div>
                        <div class="fw-medium">{{ str_replace(['_', '.'], ' ', $activity['action'] ?: 'Event') }}</div>
                        <div class="text-secondary small">{{ $activity['entity_type'] ?: 'System' }} · Institution #{{ $activity['tenant_id'] ?? 'Platform' }} · Actor #{{ $activity['actor_user_id'] ?? 'System' }}</div>
                    </div>
                    <div class="text-secondary small text-nowrap">{{ $activity['occurred_at'] ? \Illuminate\Support\Carbon::parse($activity['occurred_at'])->format('d M H:i') : '—' }}</div>
                </div>
            </div>
        @empty
            <div class="list-group-item text-center text-secondary py-4">No recent audit activity available.</div>
        @endforelse
    </div>
</div>
