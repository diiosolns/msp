@extends('layouts.tenant')
@section('title', 'Loan Appraisals')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
  <div class="col"><div class="page-pretitle">Loans / Assessment</div><h2 class="page-title">Loan Appraisals</h2><div class="text-secondary mt-1">Financial assessments and recommendations</div></div>
  @if(Route::has('loans.appraisals.create'))<div class="col-auto ms-auto"><a class="btn btn-primary" href="{{ route('loans.appraisals.create') }}"><i class="ti ti-plus me-1"></i> New Appraisal</a></div>@endif
</div></div></div>
<div class="page-body"><div class="container-xl">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('loans.appraisals.index') }}"><div class="row g-2">
    <div class="col-md-5"><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Application number or client name"></div>
    <div class="col-md-3"><select name="recommendation" class="form-select"><option value="">All recommendations</option>@foreach($recommendations as $value => $label)<option value="{{ $value }}" @selected(request('recommendation') === $value)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-md-2"><select name="branch_id" class="form-select"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id') === (string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
    <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill">Filter</button><a href="{{ route('loans.appraisals.index') }}" class="btn btn-outline-secondary">Reset</a></div>
  </div></form></div></div>
  <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table table-hover"><thead><tr><th>Application</th><th>Client</th><th>Officer</th><th>Income</th><th>Debt ratio</th><th>Recommended</th><th>Recommendation</th><th>Appraised</th><th></th></tr></thead><tbody>
  @forelse($records as $record)
    <tr><td><a href="{{ route('loans.appraisals.show', $record->id) }}" class="fw-semibold">{{ $record->application?->application_number ?? '#'.$record->application_id }}</a></td>
      <td>{{ trim(($record->application?->client?->first_name ?? '').' '.($record->application?->client?->last_name ?? '')) ?: ($record->application?->client?->business_name ?? '—') }}</td>
      <td>{{ $record->officer?->name ?? $record->officer?->full_name ?? 'User #'.$record->officer_id }}</td>
      <td class="text-nowrap">{{ \App\Support\Ui\Money::text($record->income, 2) }}</td><td>{{ $record->debt_service_ratio === null ? '—' : \App\Support\Ui\Money::text($record->debt_service_ratio, 2).'%' }}</td>
      <td class="text-nowrap">{{ \App\Support\Ui\Money::text($record->recommended_amount, 2) }}</td><td>{{ $recommendations[$record->recommendation] ?? ucfirst(str_replace('_', ' ', $record->recommendation)) }}</td>
      <td class="text-nowrap">{{ $record->appraised_at?->format('d M Y') ?? '—' }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.appraisals.show', $record->id) }}">View</a></td></tr>
  @empty<tr><td colspan="9" class="text-center text-secondary py-5">No loan appraisals found.</td></tr>@endforelse
  </tbody></table></div><div class="card-footer">{{ $records->links() }}</div></div>
</div></div>
@endsection
