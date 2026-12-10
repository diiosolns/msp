@php
    $badge = match(strtolower($status ?? '')) {
        'active' => 'bg-success-lt', 'trialing' => 'bg-azure-lt',
        'pending' => 'bg-yellow-lt', 'past_due' => 'bg-orange-lt',
        'suspended', 'cancelled' => 'bg-danger-lt',
        'expired' => 'bg-secondary-lt', default => 'bg-secondary-lt',
    };
@endphp
<span class="badge {{ $badge }}">{{ ucwords(str_replace('_', ' ', $status ?? 'Unknown')) }}</span>
