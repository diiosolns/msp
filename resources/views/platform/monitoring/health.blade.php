@extends('layouts.platform')
@section('title', 'System Health')
@section('content')
    @include('platform.monitoring.partials.header', ['title' => 'System Health', 'description' => 'Live application dependency checks and operational indicators.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.monitoring.partials.navigation')
        @include('platform.monitoring.partials.alerts')
        <div class="row row-cards mb-3">
            @foreach($checks as $name => $check)
                <div class="col-md-6 col-xl-3"><div class="card"><div class="card-body"><div class="text-secondary text-uppercase small">{{ str_replace('_', ' ', $name) }}</div>
                    <div class="mt-2"><span class="badge {{ $check['status'] === 'healthy' ? 'bg-success-lt' : ($check['status'] === 'warning' ? 'bg-warning-lt' : 'bg-danger-lt') }}">{{ ucfirst($check['status']) }}</span></div>
                    <p class="text-secondary small mt-2 mb-0">{{ $check['detail'] }}</p>
                </div></div></div>
            @endforeach
        </div>
        <div class="row row-cards">
            <div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">System Information</h3></div><div class="card-body"><dl class="row mb-0">
                <dt class="col-5">Environment</dt><dd class="col-7">{{ app()->environment() }}</dd>
                <dt class="col-5">PHP</dt><dd class="col-7">{{ PHP_VERSION }}</dd>
                <dt class="col-5">Laravel</dt><dd class="col-7">{{ app()->version() }}</dd>
                <dt class="col-5">Queue connection</dt><dd class="col-7">{{ config('queue.default') }}</dd>
                <dt class="col-5">Checked at</dt><dd class="col-7">{{ $checkedAt->format('Y-m-d H:i:s T') }}</dd>
            </dl></div></div></div>
            <div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Application Log Metadata</h3></div><div class="card-body">
                @if(count($logs))<div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Timestamp</th><th>Level</th></tr></thead><tbody>
                    @foreach($logs as $entry)<tr><td>{{ $entry['time'] }}</td><td><span class="badge {{ $entry['level'] === 'ERROR' ? 'bg-danger-lt' : ($entry['level'] === 'WARNING' ? 'bg-warning-lt' : 'bg-secondary-lt') }}">{{ $entry['level'] }}</span></td></tr>@endforeach
                </tbody></table></div>
                @else<p class="text-secondary mb-0">Log metadata is disabled or unavailable. Raw application log messages are never displayed here because they may contain confidential data.</p>@endif
            </div><div class="card-footer text-secondary small">Source: configured Laravel application log. This is not an external uptime monitor.</div></div></div>
        </div>
    </div></div>
@endsection
