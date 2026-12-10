<div class="row row-cards mb-3">
    <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">Total records</div><div class="h1 mb-0">{{ number_format($stats['total']) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">Today</div><div class="h1 mb-0">{{ number_format($stats['today']) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">Last 30 days</div><div class="h1 mb-0">{{ number_format($stats['last_30_days']) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">{{ isset($stats['critical']) ? 'Critical (30 days)' : 'Monitoring' }}</div><div class="h1 mb-0">{{ isset($stats['critical']) ? number_format($stats['critical']) : 'Read-only' }}</div></div></div></div>
</div>
