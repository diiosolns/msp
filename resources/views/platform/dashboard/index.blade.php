@extends('layouts.platform')
@section('title', 'Platform Dashboard')
@section('content')
<div class="page-wrapper">
    <div class="page-header d-print-none">
        <div class="container-xl">
            <div class="row g-2 align-items-center">
                <div class="col">
                    <div class="page-pretitle">Platform Administration</div>
                    <h2 class="page-title">Platform Overview</h2>
                    <div class="text-secondary mt-1">Institution, subscription, billing and operational indicators across the SaaS platform.</div>
                </div>
                <div class="col-auto ms-auto d-print-none">
                    <div class="d-flex flex-wrap gap-2">
                        <form method="GET" action="{{ route('platform.dashboard') }}">
                            <label class="visually-hidden" for="dashboard-period">Reporting period</label>
                            <select id="dashboard-period" name="days" class="form-select" onchange="this.form.submit()">
                                @foreach($periodOptions as $option)
                                    <option value="{{ $option }}" @selected($days === $option)>Last {{ $option }} days</option>
                                @endforeach
                            </select>
                        </form>
                        <a class="btn btn-outline-primary" href="{{ route('platform.dashboard.export-summary', ['days' => $days]) }}">
                            Export Summary CSV
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="page-body">
        <div class="container-xl">
            @if(count($overview['unavailable_tables'] ?? []))
                <div class="alert alert-warning" role="alert">
                    Some dashboard metrics are unavailable because their database tables are missing:
                    <span class="fw-semibold">{{ implode(', ', $overview['unavailable_tables']) }}</span>.
                    Missing metrics are displayed as unavailable, not zero.
                </div>
            @endif
            @include('platform.dashboard.partials.metrics')
            <div class="row row-cards mt-1">
                <div class="col-lg-6">@include('platform.dashboard.partials.growth-chart')</div>
                <div class="col-lg-6">@include('platform.dashboard.partials.revenue-chart')</div>
                <div class="col-lg-7">@include('platform.dashboard.partials.institutions')</div>
                <div class="col-lg-5">@include('platform.dashboard.partials.alerts')</div>
                <div class="col-lg-7">@include('platform.dashboard.partials.subscriptions')</div>
                <div class="col-lg-5">@include('platform.dashboard.partials.activity')</div>
                <div class="col-lg-7">@include('platform.dashboard.partials.billing')</div>
                <div class="col-lg-5">@include('platform.dashboard.partials.operations')</div>
            </div>
            <div class="text-secondary small mt-3">
                Generated {{ $overview['generated_at'] ?? '—' }}. Financial figures are separated by currency.
                Gross payments are not net revenue; health counters are not uptime measurements.
            </div>
        </div>
    </div>
</div>
@endsection
@include('partials.assets.charts')
@push('scripts')
    @include('platform.dashboard.partials.chart-scripts')
@endpush
