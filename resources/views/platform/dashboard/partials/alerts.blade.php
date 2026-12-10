<div class="card h-100">
    <div class="card-header"><h3 class="card-title">Attention Required</h3></div>
    <div class="list-group list-group-flush">
        @foreach($alerts as $alert)
            <div class="list-group-item">
                <div class="row align-items-center">
                    <div class="col"><div class="fw-medium">{{ $alert['label'] }}</div><div class="text-secondary small">{{ str_replace('_', ' ', $alert['code']) }}</div></div>
                    <div class="col-auto">
                        @if(!$alert['available'])
                            <span class="badge bg-secondary-lt">Unavailable</span>
                        @elseif($alert['requires_attention'])
                            <span class="badge bg-red-lt">{{ number_format($alert['count']) }}</span>
                        @else
                            <span class="badge bg-green-lt">0</span>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
