@php
    $cards = [
        ['label' => 'Institutions', 'value' => data_get($overview, 'institutions.total'), 'sub' => 'Total registered', 'color' => 'primary', 'icon' => '🏢'],
        ['label' => 'Active Institutions', 'value' => data_get($overview, 'institutions.active'), 'sub' => 'Currently active', 'color' => 'green', 'icon' => '✓'],
        ['label' => 'Platform Users', 'value' => data_get($overview, 'users.total'), 'sub' => 'Across all institutions', 'color' => 'azure', 'icon' => '👤'],
        ['label' => 'Active Subscriptions', 'value' => data_get($overview, 'subscriptions.active'), 'sub' => 'Active subscriptions', 'color' => 'purple', 'icon' => '↻'],
        ['label' => 'New Institutions', 'value' => data_get($overview, 'institutions.new_in_period'), 'sub' => 'Last '.$days.' days', 'color' => 'cyan', 'icon' => '+'],
        ['label' => 'Overdue Invoices', 'value' => data_get($overview, 'billing.overdue_invoices'), 'sub' => 'Requires review', 'color' => 'yellow', 'icon' => '!'],
        ['label' => 'Failed Jobs', 'value' => data_get($overview, 'system.failed_jobs'), 'sub' => 'Background processing', 'color' => 'red', 'icon' => '⚠'],
        ['label' => 'Expiring Subscriptions', 'value' => data_get($overview, 'subscriptions.expiring_30_days'), 'sub' => 'Next 30 days', 'color' => 'orange', 'icon' => '◷'],
    ];
@endphp
<div class="row row-cards">
    @foreach($cards as $card)
        <div class="col-sm-6 col-lg-3">
            <div class="card card-sm h-100">
                <div class="card-body p-3">
                    <div class="row align-items-center">
                        <div class="col-auto"><span class="bg-{{ $card['color'] }}-lt avatar avatar-square fw-bold">{{ $card['icon'] }}</span></div>
                        <div class="col">
                            <div class="subheader">{{ $card['label'] }}</div>
                            <div class="h3 m-0">{{ $card['value'] === null ? '—' : number_format((int) $card['value']) }}</div>
                        </div>
                    </div>
                    <div class="text-secondary small mt-2">{{ $card['sub'] }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>
