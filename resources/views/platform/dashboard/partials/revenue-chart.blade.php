@php($paymentCurrencies = array_keys($revenueTrend['currencies'] ?? []))
<div class="card h-100">
    <div class="card-body">
        <div class="d-flex align-items-start justify-content-between gap-3">
            <div>
                <div class="subheader">Gross Successful Payments</div>
                <h3 class="card-title mb-0">Subscription collections trend</h3>
                <div class="text-secondary small">Per currency; not net revenue or MRR</div>
            </div>
            <div>
                <label for="platform-revenue-currency" class="visually-hidden">Currency</label>
                <select id="platform-revenue-currency" class="form-select form-select-sm" @disabled(!count($paymentCurrencies))>
                    @forelse($paymentCurrencies as $currency)
                        <option value="{{ $currency }}">{{ $currency }}</option>
                    @empty
                        <option>No data</option>
                    @endforelse
                </select>
            </div>
        </div>
        <div id="platform-payments-chart" style="min-height:240px" role="img" aria-label="Successful subscription payments over time by selected currency"></div>
        <div id="platform-payments-fallback" class="text-secondary small d-none">No payment trend available for this selection.</div>
    </div>
</div>
