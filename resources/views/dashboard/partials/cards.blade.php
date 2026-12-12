@php
    // Tabler-style outline icons, keyed by metric rather than card position.
    $metricIcons = [
        'clients' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'active_clients' => '<circle cx="9" cy="7" r="4"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 11l2 2l4-4"/>',
        'new_clients' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6m-3-3h6"/>',
        'active_loans' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M16 15h2"/>',
        'portfolio' => '<path d="M3 7h18v14H3zM3 7l3-4h12l3 4M8 14h8m-4-4v8"/>',
        'par30' => '<path d="M12 3l9 16H3zM12 9v4m0 3h.01"/>',
        'savings' => '<path d="M4 10V7a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v3M4 10h16v10H4zM15 14h5v4h-5a2 2 0 0 1 0-4z"/>',
        'pending_applications' => '<path d="M8 3H5a2 2 0 0 0-2 2v16h14v-4M8 3v4h6V3H8zM7 12h5M7 16h4"/><circle cx="18" cy="9" r="4"/><path d="M18 7v2l1 1"/>',
        'new_applications' => '<path d="M8 3H5a2 2 0 0 0-2 2v16h14v-6M8 3v4h6V3H8zM7 12h5M7 16h5M19 5v8m-4-4h8"/>',
        'repayments' => '<path d="M3 7h18v12H3zM3 11h18M7 15h4M17 3l3 3l-3 3"/>',
        'cash_movement' => '<path d="M3 7h18v12H3zM3 11h18M7 15h4M16 15h4m-2-2v4"/>',
        'journal_entries' => '<path d="M5 3h12l3 3v15H5zM17 3v4h3M9 11h7M9 15h7M9 19h4"/>',
        'branches' => '<path d="M3 21V7l9-4l9 4v14M3 21h18M9 21v-7h6v7M7 9h.01M12 9h.01M17 9h.01"/>',
    ];
    $iconColors = ['text-primary bg-primary-lt', 'text-azure bg-azure-lt', 'text-green bg-green-lt', 'text-yellow bg-yellow-lt', 'text-purple bg-purple-lt', 'text-cyan bg-cyan-lt'];
@endphp
<div class="row row-cards mb-3">
    @foreach($data['cards'] as $i => $card)
        <div class="col-sm-6 col-lg-3">
            <div class="card card-sm h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-start gap-3">
                        <span class="avatar avatar-square flex-shrink-0 {{ $iconColors[$i % count($iconColors)] }}" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">{!! $metricIcons[$card['key']] ?? '<circle cx="12" cy="12" r="9"/><path d="M12 8v4l3 2"/>' !!}</svg>
                        </span>
                        <div class="flex-fill" style="min-width:0">
                            <div class="subheader text-truncate" title="{{ $card['label'] }}">{{ $card['label'] }}</div>
                            <div class="h3 mb-0 text-truncate" title="{{ $card['value'] ?? 'Not available' }}">
                                @if($card['value'] === null)
                                    <span class="text-secondary">N/A</span>
                                @elseif($card['money'])
                                    {{ $context['currency'] }} {{ \App\Support\Ui\Money::text($card['value'], 2) }}
                                @elseif($card['key'] === 'par30')
                                    {{ $card['value'] }}%
                                @else
                                    {{ number_format((int) $card['value']) }}
                                @endif
                            </div>
                        </div>
                    </div>
                    @if($card['note'])<div class="small text-secondary mt-2">{{ $card['note'] }}</div>@endif
                </div>
            </div>
        </div>
    @endforeach
</div>
