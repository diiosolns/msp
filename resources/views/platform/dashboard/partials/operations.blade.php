@php
    $operations = data_get($overview, 'operations', []);
    $health = data_get($overview, 'system', []);
    $labels = [
        'branches' => 'Branches', 'active_branches' => 'Active Branches',
        'clients' => 'Clients', 'active_clients' => 'Active Clients',
        'loan_accounts' => 'Loan Accounts', 'active_loans' => 'Active Loans',
        'savings_accounts' => 'Savings Accounts', 'active_savings_accounts' => 'Active Savings Accounts',
        'connected_integrations' => 'Active Integrations',
    ];
    $systemLabels = [
        'queued_jobs' => 'Queued Jobs', 'failed_jobs' => 'Failed Jobs',
        'failed_billing_payments' => 'Failed Subscription Payments',
        'failed_integrations' => 'Failed Integrations', 'failed_notifications' => 'Failed Notifications',
    ];
@endphp
<div class="card h-100">
    <div class="card-header"><h3 class="card-title">Operations Overview</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter table-striped card-table">
            <thead><tr><th>Indicator</th><th class="text-end">Count</th></tr></thead>
            <tbody>
                @foreach($labels as $key => $label)
                    <tr><td>{{ $label }}</td><td class="text-end fw-medium">{{ ($operations[$key] ?? null) === null ? '—' : number_format($operations[$key]) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-header"><h3 class="card-title">System Indicators</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter table-striped card-table">
            <thead><tr><th>Indicator</th><th class="text-end">Count</th></tr></thead>
            <tbody>
                @foreach($systemLabels as $key => $label)
                    <tr><td>{{ $label }}</td><td class="text-end fw-medium">{{ ($health[$key] ?? null) === null ? '—' : number_format($health[$key]) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer text-secondary small">Aggregate counts only; no client or borrower records are exposed.</div>
</div>
