<div class="card"><div class="card-header"><h3 class="card-title">Record details</h3></div><div class="table-responsive">
<table class="table card-table table-vcenter"><tbody>
@foreach($fields as $label => $value)
<tr><th class="w-25 text-secondary">{{ $label }}</th><td>{{ $value === null || $value === '' ? '—' : $value }}</td></tr>
@endforeach
</tbody></table></div></div>
