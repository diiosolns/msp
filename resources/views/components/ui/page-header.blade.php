{{-- Phase 7B: page title, optional pretitle/subtitle and status, and the page's actions (primary action last
     or first as the page decides). Actions wrap below the title on narrow screens. --}}
@props(['title', 'pretitle' => null, 'subtitle' => null])
<div {{ $attributes->class(['page-header', 'mb-3', 'mt-0']) }}>
    <div class="row g-2 align-items-center">
        <div class="col-12 col-md">
            @if($pretitle)<div class="page-pretitle">{{ $pretitle }}</div>@endif
            <h2 class="page-title">{{ $title }} @isset($status){{ $status }}@endisset</h2>
            @if($subtitle)<div class="text-secondary mt-1">{{ $subtitle }}</div>@endif
            @isset($meta)<div class="text-secondary mt-1">{{ $meta }}</div>@endisset
        </div>
        @isset($actions)
            <div class="col-12 col-md-auto ms-md-auto d-print-none"><div class="msp-actions">{{ $actions }}</div></div>
        @endisset
    </div>
</div>
