<!doctype html>
<html><head><meta charset="UTF-8"><style>
@page { margin: 24px 28px 42px 28px; }
body { font-family: DejaVu Sans, sans-serif; color: #1d2939; font-size: 9px; }
.header { border-bottom: 3px solid #17365d; padding-bottom: 12px; margin-bottom: 14px; }
.logo { width: 78px; max-height: 65px; object-fit: contain; vertical-align: middle; }
.institution { font-size: 19px; font-weight: bold; color: #17365d; }
.title { font-size: 15px; font-weight: bold; margin: 13px 0 5px; }
.muted { color: #667085; }
.meta { background: #f1f5f9; padding: 9px; margin-bottom: 13px; }
.summary { margin: 10px 0; }
.summary td { padding: 6px 12px 6px 0; }
table.data { width: 100%; border-collapse: collapse; table-layout: fixed; }
.data th { background: #17365d; color: white; padding: 7px 5px; text-align: left; }
.data td { padding: 6px 5px; border-bottom: 1px solid #e4e7ec; word-wrap: break-word; }
.data tr:nth-child(even) { background: #f8fafc; }
.footer { position: fixed; bottom: -26px; left: 0; right: 0; border-top: 1px solid #ddd; padding-top: 7px; color: #667085; font-size: 8px; }
</style></head><body>
<div class="header"><table width="100%"><tr>
    @if($branding['logo'])<td style="width:90px"><img class="logo" src="{{ $branding['logo'] }}" alt="Institution logo"></td>@endif
    <td><div class="institution">{{ $branding['institution'] }}</div>
        <div>{{ $branding['institutionCode'] ? 'Institution code: '.$branding['institutionCode'] : '' }}</div>
        @if($branding['branch'])<div><b>Branch:</b> {{ $branding['branch'] }} {{ $branding['branchCode'] ? '('.$branding['branchCode'].')' : '' }}</div>
        @else<div>Scope: {{ $filters['branch_id'] ? 'Selected branch' : 'Institution / authorized branches' }}</div>@endif
    </td><td align="right"><div class="muted">CONFIDENTIAL · INTERNAL USE</div><div>{{ $generatedAt->format('d M Y H:i') }}</div></td>
</tr></table></div>
<div class="title">{{ $definition['title'] }}</div><div class="muted">{{ $definition['description'] }}</div>
<div class="meta"><b>Period:</b> {{ $filters['from'] ?: 'Beginning' }} to {{ $filters['to'] ?: 'Latest' }}
    &nbsp;&nbsp; <b>Currency:</b> {{ $branding['currency'] }}
    &nbsp;&nbsp; <b>Records:</b> {{ $rows->count() }}
    @if($filters['search']) &nbsp;&nbsp; <b>Search:</b> {{ $filters['search'] }} @endif
</div>
@if($summary)<table class="summary"><tr>@foreach($summary as $label => $value)
    <td><div class="muted">{{ $label }}</div><b>{{ is_numeric($value) ? \App\Support\Ui\Money::text($value, 2) : $value }}</b></td>
@endforeach</tr></table>@endif
<table class="data"><thead><tr>@foreach($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
<tbody>@forelse($rows as $row)<tr>@foreach($headings as $heading)<td>{{ $row[$heading] ?? '—' }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($headings) }}">No records found for the selected criteria.</td></tr>@endforelse</tbody></table>
<div class="footer">{{ $branding['institution'] }} · {{ $definition['title'] }} · Generated {{ $generatedAt->format('Y-m-d H:i') }}
    <span style="float:right">Internal reporting only · Balances are current snapshots</span>
</div></body></html>
