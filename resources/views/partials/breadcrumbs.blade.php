{{-- Phase 7B: predictable breadcrumbs above every authenticated page, built by partials.sidebar from the
     navigation this user may see (no link to a page the user cannot open). The last crumb is the page title. --}}
@php
    $mspCrumbs = (array) request()->attributes->get('msp.breadcrumbs', []);
    $mspTitle = trim((string) $__env->yieldContent('title'));
    $mspLast = end($mspCrumbs) ?: null;
@endphp
@if($mspCrumbs)
    <nav class="container-xl msp-breadcrumb d-print-none" aria-label="Breadcrumb">
        <ol class="breadcrumb">
            @foreach($mspCrumbs as $crumb)
                @if(!empty($crumb['url']))
                    <li class="breadcrumb-item"><a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a></li>
                @elseif(!empty($crumb['current']))
                    <li class="breadcrumb-item active" aria-current="page">{{ $crumb['label'] }}</li>
                @else
                    <li class="breadcrumb-item">{{ $crumb['label'] }}</li>
                @endif
            @endforeach
            @if(empty($mspLast['current']) && $mspTitle !== '' && $mspTitle !== ($mspLast['label'] ?? null))
                <li class="breadcrumb-item active" aria-current="page">{{ $mspTitle }}</li>
            @endif
        </ol>
    </nav>
@endif
