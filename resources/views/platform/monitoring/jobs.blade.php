@extends('layouts.platform')
@section('title', 'Background Jobs')
@section('content')
    @include('platform.monitoring.partials.header', ['title' => 'Background Jobs', 'description' => 'Inspect database-queued jobs and recent job batches.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.monitoring.partials.navigation')
        <div class="row row-cards mb-3">
            @foreach($counts as $label => $value)<div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary text-uppercase">{{ ucfirst($label) }}</div><div class="h1 mb-0">{{ $value ?? 'N/A' }}</div></div></div></div>@endforeach
        </div>
        <div class="card mb-3"><div class="card-header"><div class="row g-2 w-100 align-items-center"><div class="col"><h3 class="card-title">Queued Jobs</h3></div><div class="col-auto"><form method="GET" class="d-flex gap-2">
            <input class="form-control" type="search" name="search" placeholder="Search job ID..." value="{{ request('search') }}">
            <select class="form-select" name="queue"><option value="">All queues</option>@foreach($queueNames as $queue)<option value="{{ $queue }}" @selected(request('queue') === $queue)>{{ $queue }}</option>@endforeach</select>
            <button class="btn btn-primary">Filter</button><a href="{{ route('platform.monitoring.jobs') }}" class="btn">Reset</a>
        </form></div></div></div>
        <div class="table-responsive"><table class="table table-vcenter table-striped card-table"><thead><tr><th>ID</th><th>Queue</th><th>Attempts</th><th>State</th><th>Available</th><th>Created</th></tr></thead><tbody>
            @forelse($jobs as $job)<tr><td class="fw-semibold">{{ $job->id }}</td><td>{{ $job->queue }}</td><td>{{ $job->attempts }}</td><td><span class="badge {{ $job->reserved_at ? 'bg-warning-lt' : 'bg-primary-lt' }}">{{ $job->reserved_at ? 'Reserved' : 'Pending' }}</span></td><td>{{ \Carbon\Carbon::createFromTimestamp($job->available_at)->format('Y-m-d H:i') }}</td><td>{{ \Carbon\Carbon::createFromTimestamp($job->created_at_epoch)->format('Y-m-d H:i') }}</td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-5">No queued jobs found.</td></tr>@endforelse
        </tbody></table></div><div class="card-footer">{{ $jobs->links() }}</div></div>
        <div class="card"><div class="card-header"><h3 class="card-title">Recent Job Batches</h3></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Batch ID</th><th>Name</th><th>Total</th><th>Pending</th><th>Failed</th><th>State</th></tr></thead><tbody>
            @forelse($batches as $batch)<tr><td><code>{{ $batch->batch_id }}</code></td><td>{{ $batch->name }}</td><td>{{ $batch->total_jobs }}</td><td>{{ $batch->pending_jobs }}</td><td>{{ $batch->failed_jobs }}</td><td><span class="badge {{ $batch->cancelled_at ? 'bg-danger-lt' : ($batch->finished_at ? 'bg-success-lt' : 'bg-warning-lt') }}">{{ $batch->cancelled_at ? 'Cancelled' : ($batch->finished_at ? 'Finished' : 'In progress') }}</span></td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-4">No batches found.</td></tr>@endforelse
        </tbody></table></div></div>
        <p class="text-secondary small mt-3">Note: These counts cover the custom database queue tables only. Redis, SQS, and other queue backends require separate monitoring.</p>
    </div></div>
@endsection
