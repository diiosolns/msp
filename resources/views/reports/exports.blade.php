@extends('layouts.app')
@section('title', 'Report Export History')
@section('content')
@include('reports.partials.header', ['title' => 'Report Export History', 'subtitle' => 'Private report files and download audit trail'])
<div class="page-body"><div class="container-xl"><div class="card">
    @if($logs === null)
        <div class="card-body"><div class="alert alert-warning mb-0">The existing report_exports table was not found. Please check the database connection.</div></div>
    @else
    <div class="table-responsive"><table class="table table-vcenter card-table">
        <thead><tr><th>Requested</th><th>Report</th><th>Format</th><th>Scope</th><th>Requested by</th><th>Rows</th><th>Status</th><th>Expires</th><th class="text-end">File</th></tr></thead>
        <tbody>@forelse($logs as $log)
            @php
                $format = $log->export_format ?: '—';
                $branchId = $log->filter_data['branch_id'] ?? null;
                $expired = $log->expires_at && \Illuminate\Support\Carbon::parse($log->expires_at)->isPast();
            @endphp
            <tr>
                <td>{{ $log->created_at }}</td>
                <td>{{ ucfirst($log->report_type) }}</td>
                <td><span class="badge bg-blue-lt">{{ strtoupper($format) }}</span></td>
                <td>{{ $branchId ? 'Branch #'.$branchId : 'Institution / authorized scope' }}</td>
                <td>{{ $log->requested_by }}</td>
                <td>{{ isset($log->filter_data['row_count']) ? number_format((int)$log->filter_data['row_count']) : '—' }}</td>
                <td><span class="badge {{ $log->status === 'completed' ? 'bg-green-lt' : 'bg-yellow-lt' }}">{{ ucfirst($log->status) }}</span></td>
                <td>{{ $log->expires_at ?? '—' }}</td>
                <td class="text-end">
                    @if($log->status === 'completed' && !$expired && $log->file_path && ($ownerScope || $branchId))
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('reports.exports.download', ['export' => $log->id]) }}"><i class="ti ti-download me-1"></i>Download</a>
                    @else
                        <span class="text-secondary">{{ $expired ? 'Expired' : (!$ownerScope && !$branchId ? 'Restricted scope' : 'Unavailable') }}</span>
                    @endif
                </td>
            </tr>
        @empty<tr><td colspan="9" class="text-center text-secondary py-5">No exports have been recorded for your institution.</td></tr>@endforelse</tbody>
    </table></div>
    @if($logs->hasPages())<div class="card-footer">{{ $logs->links() }}</div>@endif
    @endif
</div></div></div>
@endsection
