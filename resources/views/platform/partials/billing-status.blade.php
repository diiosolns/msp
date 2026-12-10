@php
    $value = strtolower((string) ($status ?? 'unknown'));
    $color = match ($value) {
        'paid', 'completed' => 'bg-success-lt',
        'issued', 'pending' => 'bg-info-lt',
        'partial' => 'bg-warning-lt',
        'overdue', 'failed' => 'bg-danger-lt',
        'void', 'reversed' => 'bg-secondary-lt',
        default => 'bg-secondary-lt',
    };
@endphp
<span class="badge {{ $color }}">{{ ucwords(str_replace('_', ' ', $value)) }}</span>
