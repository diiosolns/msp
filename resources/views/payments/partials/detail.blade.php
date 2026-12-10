<div class="card mb-3"><div class="card-header"><h3 class="card-title">{{ $heading ?? 'Record details' }}</h3></div><div class="card-body"><div class="row g-3">
@foreach($fields as $label=>$value)<div class="col-12 col-md-6"><div class="text-secondary small mb-1">{{ $label }}</div><div class="fw-medium text-break">{{ $value === null || $value === '' ? '—' : $value }}</div></div>@endforeach
</div></div></div>
