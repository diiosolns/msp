@extends('layouts.platform')

@section('title', 'Report Export Details')

@section('content')
    @include('platform.reports.partials.header', [
        'title' => 'Report Export #'.$export->id,
        'description' => 'Review export parameters, processing status, and available actions.'
    ])
    <div class="page-body">
        <div class="container-xl">
            @include('platform.reports.partials.alerts')
            @php
                $expired = $export->expires_at && \Illuminate\Support\Carbon::parse($export->expires_at)->isPast();
                $statusClass = $export->status === 'failed' ? 'bg-danger-lt' : ($expired ? 'bg-secondary-lt' : ($export->status === 'completed' ? 'bg-success-lt' : 'bg-warning-lt'));
            @endphp
            <div class="card">
                <div class="card-header"><h3 class="card-title">Export Information</h3></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-md-3">Export ID</dt><dd class="col-md-9">#{{ $export->id }}</dd>
                        <dt class="col-md-3">Institution</dt><dd class="col-md-9">{{ $export->tenant_id === null ? 'Platform-wide' : ($tenant->legal_name ?? 'Tenant #'.$export->tenant_id) }}</dd>
                        <dt class="col-md-3">Report Type</dt><dd class="col-md-9">{{ $types[$export->report_type] ?? $export->report_type }}</dd>
                        <dt class="col-md-3">Status</dt><dd class="col-md-9"><span class="badge {{ $statusClass }}">{{ $expired ? 'Expired' : ucfirst($export->status) }}</span></dd>
                        <dt class="col-md-3">Requested By</dt><dd class="col-md-9">User #{{ $export->requested_by }}</dd>
                        <dt class="col-md-3">Requested At</dt><dd class="col-md-9">{{ $export->created_at ?? '—' }}</dd>
                        <dt class="col-md-3">Completed At</dt><dd class="col-md-9">{{ $export->completed_at ?? 'Not completed' }}</dd>
                        <dt class="col-md-3">Expires At</dt><dd class="col-md-9">{{ $export->expires_at ?? 'Not set' }}</dd>
                        <dt class="col-md-3">From Date</dt><dd class="col-md-9">{{ $filters['from'] ?? 'All dates' }}</dd>
                        <dt class="col-md-3">To Date</dt><dd class="col-md-9">{{ $filters['to'] ?? 'All dates' }}</dd>
                        <dt class="col-md-3">Record Status Filter</dt><dd class="col-md-9">{{ $filters['status'] ?? 'All statuses' }}</dd>
                    </dl>
                    <hr>
                    <div class="d-flex flex-wrap gap-2">
                        @if($export->status === 'completed' && !$expired && $export->file_path)
                            <a href="{{ route('platform.reports.download', $export->id) }}" class="btn btn-primary">Download CSV</a>
                        @endif
                        @if($export->status === 'failed')
                            <form method="POST" action="{{ route('platform.reports.retry', $export->id) }}">
                                @csrf
                                <button type="submit" class="btn btn-warning">Retry Generation</button>
                            </form>
                        @endif
                        @if($export->status !== 'processing')
                            <form method="POST" action="{{ route('platform.reports.destroy', $export->id) }}" onsubmit="return confirm('Delete this export record and its generated file? Source data will remain unchanged.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">Delete Export</button>
                            </form>
                        @endif
                        <a href="{{ route('platform.reports.index') }}" class="btn">Back</a>
                    </div>
                </div>
            </div>
            <p class="text-secondary small mt-3">Exports are generated synchronously. A failed export can be retried after resolving its source or filter issue. Deleting an export does not delete any source records.</p>
        </div>
    </div>
@endsection
