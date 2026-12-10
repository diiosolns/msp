<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">{{ $heading }}</h3></div>
    <div class="card-body">
        <dl class="row mb-0">
            @foreach($fields as $label => $value)
                <dt class="col-md-3">{{ $label }}</dt>
                <dd class="col-md-9 text-break">{{ $value === null || $value === '' ? '—' : $value }}</dd>
            @endforeach
        </dl>
    </div>
</div>
