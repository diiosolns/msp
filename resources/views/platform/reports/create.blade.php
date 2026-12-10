@extends('layouts.platform')

@section('title', 'Generate Platform Report')

@section('content')
    @include('platform.reports.partials.header', [
        'title' => 'Generate Report',
        'description' => 'Export platform-wide or institution-specific operational and administrative data.'
    ])
    <div class="page-body">
        <div class="container-xl">
            @include('platform.reports.partials.alerts')
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    <form method="POST" action="{{ route('platform.reports.store') }}">
                        @csrf
                        <div class="card">
                            <div class="card-header"><h3 class="card-title">Report Parameters</h3></div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="tenant_id" class="form-label">Institution / Report Scope</label>
                                        <select name="tenant_id" id="tenant_id" class="form-select @error('tenant_id') is-invalid @enderror">
                                            <option value="" @selected(old('tenant_id') === null || old('tenant_id') === '')>All institutions / Platform-wide</option>
                                            @foreach($tenants as $tenant)
                                                <option value="{{ $tenant->id }}" @selected((string) old('tenant_id') === (string) $tenant->id)>{{ $tenant->legal_name }} (#{{ $tenant->id }})</option>
                                            @endforeach
                                        </select>
                                        @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="form-hint">Choose All institutions for platform-wide reports, or an institution for tenant-scoped reports. Institution memberships require a specific institution.</small>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="report_type" class="form-label required">Report Type</label>
                                        <select name="report_type" id="report_type" class="form-select @error('report_type') is-invalid @enderror" required>
                                            <option value="">Select report type...</option>
                                            @foreach(collect($definitions)->groupBy('group', true) as $group => $reports)
                                                <optgroup label="{{ $group }}">
                                                    @foreach($reports as $code => $definition)
                                                        <option value="{{ $code }}" @selected(old('report_type') === $code) @disabled(!($availability[$code] ?? false))>
                                                            {{ $definition['label'] }} ({{ $definition['scope'] === 'platform' ? 'Platform' : ($definition['scope'] === 'tenant' ? 'Institution only' : 'Either') }}){{ !($availability[$code] ?? false) ? ' — unavailable' : '' }}
                                                        </option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        @error('report_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="form-hint">Reports are grouped by Users & Institutions, Billing, Audit, Monitoring and Configuration. Platform-only reports require All institutions.</small>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="from" class="form-label">From Date</label>
                                        <input type="date" name="from" id="from" value="{{ old('from') }}" class="form-control @error('from') is-invalid @enderror">
                                        @error('from')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="form-hint">Optional. Example: 2026-01-01.</small>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="to" class="form-label">To Date</label>
                                        <input type="date" name="to" id="to" value="{{ old('to') }}" class="form-control @error('to') is-invalid @enderror">
                                        @error('to')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="form-hint">Optional. Include records through this date.</small>
                                    </div>
                                    <div class="col-12">
                                        <label for="status" class="form-label">Record Status (optional)</label>
                                        <input type="text" name="status" id="status" value="{{ old('status') }}" class="form-control @error('status') is-invalid @enderror" placeholder="e.g. active, paid, pending">
                                        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="form-hint">For reports with a status/severity field (including application logs). Leave blank for all values.</small>
                                    </div>
                                </div>
                                <div class="alert alert-info mt-3 mb-0" role="alert">
                                    <strong>Export guidance:</strong> Exports are private CSV files, limited to 5,000 rows and available for seven days. Raw logs, passwords, secrets and sensitive payloads are excluded. Some report types are platform-only.
                                </div>
                            </div>
                            <div class="card-footer d-flex justify-content-end gap-2">
                                <a href="{{ route('platform.reports.index') }}" class="btn">Cancel</a>
                                <button type="submit" class="btn btn-primary">Generate CSV Report</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
