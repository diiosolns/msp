<div class="card h-100">
    <div class="card-body">
        <div class="d-flex align-items-start justify-content-between gap-2">
            <div>
                <div class="subheader">Institution Growth</div>
                <div class="h2 mb-0">{{ data_get($overview, 'institutions.new_in_period') === null ? '—' : number_format((int) data_get($overview, 'institutions.new_in_period')) }}</div>
                <div class="text-secondary small">New registrations in the selected period</div>
            </div>
            <span class="badge bg-primary-lt">{{ $tenantGrowth['granularity'] ?? 'day' }}ly</span>
        </div>
        <div id="platform-tenant-growth-chart" style="min-height:240px" role="img" aria-label="New institution registrations over time"></div>
        <div id="platform-tenant-growth-fallback" class="text-secondary small d-none">Chart library unavailable. Use the dashboard API to retrieve trend data.</div>
    </div>
</div>
