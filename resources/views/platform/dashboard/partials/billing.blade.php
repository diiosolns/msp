<div class="card h-100">
    <div class="card-header"><h3 class="card-title">Subscription Billing by Currency</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter table-striped card-table text-nowrap">
            <thead><tr><th>Currency</th><th class="text-end">Invoices</th><th class="text-end">Billed</th><th class="text-end">Recorded Paid</th><th class="text-end">Outstanding</th></tr></thead>
            <tbody>
                @forelse(data_get($overview, 'billing.invoice_totals', []) as $line)
                    <tr>
                        <td class="fw-medium">{{ $line['currency_code'] ?: 'UNKNOWN' }}</td>
                        <td class="text-end">{{ number_format($line['invoice_count']) }}</td>
                        <td class="text-end">{{ $line['billed'] }}</td>
                        <td class="text-end">{{ $line['recorded_paid'] }}</td>
                        <td class="text-end">{{ $line['outstanding'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">No invoice totals available.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-header"><h3 class="card-title">Gross Successful Payments</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter table-striped card-table text-nowrap">
            <thead><tr><th>Currency</th><th class="text-end">Payments</th><th class="text-end">Gross Collected</th></tr></thead>
            <tbody>
                @forelse(data_get($overview, 'billing.payment_totals', []) as $line)
                    <tr><td class="fw-medium">{{ $line['currency_code'] ?: 'UNKNOWN' }}</td><td class="text-end">{{ number_format($line['payment_count']) }}</td><td class="text-end">{{ $line['gross_collected'] }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center text-secondary py-4">No successful payment totals available.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
