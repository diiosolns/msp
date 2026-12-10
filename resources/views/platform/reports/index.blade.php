@extends('layouts.platform')

@section('title', 'Platform Reports')

@section('content')
    @include('platform.reports.partials.header', [
        'title' => 'Platform Reports',
        'description' => 'Generate and securely download platform-wide or institution-specific reports.'
    ])
    <div class="page-body">
        <div class="container-xl">
            @include('platform.reports.partials.alerts')
            <div class="row row-cards mb-3">
                @foreach($summary as $label => $value)
                    <div class="col-sm-6 col-lg-3">
                        <div class="card">
                            <div class="card-body">
                                <div class="text-secondary text-uppercase small">{{ ucfirst($label) }}</div>
                                <div class="h1 mb-0">{{ number_format($value) }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="card">
                <div class="card-header">
                    <div class="row g-2 align-items-center w-100">
                        <div class="col-md-12"><h3 class="card-title">Report Exports</h3></div>
                        <div class="col-md-12">
                            <form method="GET" action="{{ route('platform.reports.index') }}" class="row g-2 justify-content-end">
                                <div class="col-sm-4">
                                    <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search institution or report..." aria-label="Search reports">
                                </div>
                                <div class="col-sm-3">
                                    <select name="report_type" class="form-select" aria-label="Report type">
                                        <option value="">All report types</option>
                                        @foreach($types as $code => $label)
                                            <option value="{{ $code }}" @selected(request('report_type') === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-sm-2">
                                    <select name="status" class="form-select" aria-label="Export status">
                                        <option value="">All statuses</option>
                                        @foreach(['processing', 'completed', 'failed'] as $status)
                                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-auto"><button type="submit" class="btn btn-primary">Filter</button></div>
                                <div class="col-auto"><a href="{{ route('platform.reports.index') }}" class="btn">Reset</a></div>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter table-striped card-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Institution</th>
                                <th>Report Type</th>
                                <th>Requested By</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Expires</th>
                                <th class="w-1">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($exports as $export)
                                @php
                                    $expired = $export->expires_at && \Illuminate\Support\Carbon::parse($export->expires_at)->isPast();
                                    $badge = match ($export->status) {
                                        'completed' => $expired ? 'bg-secondary-lt' : 'bg-success-lt',
                                        'failed' => 'bg-danger-lt',
                                        default => 'bg-warning-lt'
                                    };
                                @endphp
                                <tr>
                                    <td>#{{ $export->id }}</td>
                                    <td>{{ $export->tenant_id === null ? 'Platform-wide' : ($export->tenant_name ?? 'Tenant #'.$export->tenant_id) }}</td>
                                    <td>{{ $types[$export->report_type] ?? $export->report_type }}</td>
                                    <td>User #{{ $export->requested_by }}</td>
                                    <td><span class="badge {{ $badge }}">{{ $expired ? 'Expired' : ucfirst($export->status) }}</span></td>
                                    <td>{{ $export->created_at ?? '—' }}</td>
                                    <td>{{ $export->expires_at ?? '—' }}</td>
                                    <td>
                                        <div class="btn-list flex-nowrap">
                                            <a href="{{ route('platform.reports.show', $export->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                                            @if($export->status === 'completed' && !$expired && $export->file_path)
                                                <a href="{{ route('platform.reports.download', $export->id) }}" class="btn btn-sm btn-outline-success">CSV</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-secondary py-5">No report exports found. Generate a report to get started.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">{{ $exports->links() }}</div>
            </div>
            <p class="text-secondary small mt-3">Reports may cover the whole platform or a selected institution. Exports contain up to 5,000 rows and expire after seven days. Sensitive fields are excluded.</p>
        </div>
    </div>
@endsection
