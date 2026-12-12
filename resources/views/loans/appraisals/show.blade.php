@extends('layouts.tenant')
@section('title', 'Loan Appraisal Details')
@section('content')
@php
  $app = $record->application;
  $labels = ['recommend_approval' => 'Recommend approval', 'recommend_rejection' => 'Recommend rejection', 'needs_more_information' => 'Needs more information'];
  $canEdit = in_array($app?->status, ['submitted','under_review'], true) && (int)$record->officer_id === (int)auth()->id() && !$app?->loanApprovals()->exists();
@endphp
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Loans / Appraisals</div><h2 class="page-title">Appraisal #{{ $record->id }}</h2><div class="text-secondary mt-1">{{ $app?->application_number ?? 'Loan application' }}</div></div>
<div class="col-auto ms-auto d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('loans.appraisals.index') }}">Back to Appraisals</a>@if($canEdit && Route::has('loans.appraisals.edit'))<a class="btn btn-primary" href="{{ route('loans.appraisals.edit', $record->id) }}"><i class="ti ti-edit me-1"></i>Edit Appraisal</a>@endif</div>
</div></div></div>
<div class="page-body"><div class="container-xl">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
<div class="row row-cards"><div class="col-lg-8"><div class="card mb-3"><div class="card-header"><h3 class="card-title">Financial assessment</h3></div><div class="card-body"><div class="row g-4">
  <div class="col-sm-6"><div class="text-secondary">Monthly income</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->income, 2) }}</div></div>
  <div class="col-sm-6"><div class="text-secondary">Monthly expenses</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->expenses, 2) }}</div></div>
  <div class="col-sm-6"><div class="text-secondary">Existing monthly debt payments</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->existing_debt, 2) }}</div></div>
  <div class="col-sm-6"><div class="text-secondary">Existing debt service ratio</div><div class="fw-semibold">{{ $record->debt_service_ratio === null ? 'Not available' : \App\Support\Ui\Money::text($record->debt_service_ratio, 2).'%' }}</div></div>
  <div class="col-sm-6"><div class="text-secondary">Requested amount</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($app?->requested_amount ?? 0, 2) }}</div></div>
  <div class="col-sm-6"><div class="text-secondary">Recommended amount</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->recommended_amount, 2) }}</div></div>
  <div class="col-12"><div class="text-secondary">Recommendation</div><div class="fw-semibold">{{ $labels[$record->recommendation] ?? ucfirst(str_replace('_',' ',$record->recommendation)) }}</div></div>
  <div class="col-12"><div class="text-secondary mb-1">Assessment findings / notes</div><div class="border rounded p-3" style="white-space:pre-wrap">{{ $record->notes ?: 'No additional notes provided.' }}</div></div>
</div></div></div><div class="alert alert-info">The debt service ratio shown uses existing monthly debt payments divided by monthly income. It does not include the proposed loan repayment.</div></div>
<div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">Appraisal information</h3></div><div class="card-body"><dl class="row mb-0">
  <dt class="col-5">Application</dt><dd class="col-7">@if($app && Route::has('loans.applications.show'))<a href="{{ route('loans.applications.show', $app->id) }}">{{ $app->application_number }}</a>@else{{ $app?->application_number ?? '—' }}@endif</dd>
  <dt class="col-5">Client</dt><dd class="col-7">{{ trim(($app?->client?->first_name ?? '').' '.($app?->client?->last_name ?? '')) ?: ($app?->client?->business_name ?? '—') }}</dd>
  <dt class="col-5">Branch</dt><dd class="col-7">{{ $app?->branch?->name ?? '—' }}</dd>
  <dt class="col-5">Loan product</dt><dd class="col-7">{{ $app?->loanProduct?->name ?? '—' }}</dd>
  <dt class="col-5">Application status</dt><dd class="col-7">{{ ucfirst(str_replace('_',' ',$app?->status ?? '—')) }}</dd>
  <dt class="col-5">Officer</dt><dd class="col-7">{{ $record->officer?->name ?? $record->officer?->full_name ?? 'User #'.$record->officer_id }}</dd>
  <dt class="col-5">Appraised</dt><dd class="col-7">{{ $record->appraised_at?->format('d M Y H:i') ?? '—' }}</dd>
</dl></div></div></div></div>
</div></div>
@endsection
