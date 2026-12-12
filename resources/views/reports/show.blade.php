@extends('layouts.app')
@section('title', $definition['title'])
@section('content')
@include('reports.partials.header', ['title' => $definition['title'], 'subtitle' => $definition['description']])
<div class="page-body"><div class="container-xl">
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @include('reports.partials.filters')
    <div class="card mb-3"><div class="card-body"><div class="row align-items-center g-3">
        <div class="col"><div class="text-secondary small">Report prepared for</div>
            <div class="fw-bold">{{ $branding['institution'] }}</div>
            <div class="text-secondary">{{ $branding['branch'] ?: ($ownerScope ? 'All institution branches' : 'Authorized branches') }} · {{ $branding['currency'] }}</div>
        </div>
        @if($canExport)
        <div class="col-auto d-print-none"><div class="btn-list">
            @foreach(['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $label)
                <a class="btn btn-outline-primary" href="{{ route('reports.download', array_merge(['type' => $type, 'format' => $format], array_filter($filters, fn($v) => $v !== null && $v !== ''))) }}">
                    <i class="ti ti-download me-1"></i>{{ $label }}
                </a>
            @endforeach
        </div></div>
        @endif
    </div></div></div>
    @if(count($summary))<div class="row row-cards mb-3">
        @foreach($summary as $label => $value)
        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body">
            <div class="text-secondary text-uppercase small">{{ $label }}</div>
            <div class="h2 mb-0">{{ is_numeric($value) ? \App\Support\Ui\Money::text($value, str_contains($label, '%') ? 2 : (str_contains(strtolower($label), 'records') ? 0 : 2)) : $value }}</div>
        </div></div></div>
        @endforeach
    </div>@endif
    <div class="card"><div class="card-header"><h3 class="card-title">Report details</h3>
        <div class="card-actions text-secondary">{{ number_format($records->total()) }} records</div></div>
        <div class="table-responsive"><table class="table table-vcenter table-striped card-table">
            <thead><tr>@foreach($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>@forelse($records as $row)
                <tr>@foreach($headings as $heading)<td>{{ $row[$heading] ?? '—' }}</td>@endforeach</tr>
            @empty<tr><td colspan="{{ count($headings) }}" class="text-center text-secondary py-5">No records match the selected filters.</td></tr>@endforelse</tbody>
        </table></div>
        @if($records->hasPages())<div class="card-footer">{{ $records->links() }}</div>@endif
    </div>
    <div class="text-secondary small mt-3">Generated from authorized institution records. Current balance and arrears figures are snapshots, not historical balances. Regulatory indicators are for internal monitoring unless separately validated against prescribed returns.</div>
</div></div>
@endsection
