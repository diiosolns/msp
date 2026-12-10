@php
    $decoded = is_string($value ?? null) ? json_decode($value, true) : ($value ?? null);
    $formatted = json_last_error() === JSON_ERROR_NONE && $decoded !== null
        ? json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        : ($value ?? null);
@endphp
@if($formatted !== null && $formatted !== '')
<pre class="bg-light rounded p-3 mb-0 overflow-auto" style="max-height:420px;white-space:pre-wrap;overflow-wrap:anywhere">{{ $formatted }}</pre>
@else
<span class="text-secondary">No data recorded</span>
@endif
