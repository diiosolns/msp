@props(['title' => null, 'subtitle' => null])
<div {{ $attributes->class(['card']) }}>
    @if($title || isset($header))
        <div class="card-header">
            <div>
                @if($title)<h3 class="card-title">{{ $title }}</h3>@endif
                @if($subtitle)<p class="card-subtitle">{{ $subtitle }}</p>@endif
            </div>
            @isset($header)<div class="card-actions">{{ $header }}</div>@endisset
        </div>
    @endif
    <div class="card-body">{{ $slot }}</div>
</div>
