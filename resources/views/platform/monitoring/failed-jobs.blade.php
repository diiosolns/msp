@extends('layouts.platform')
@section('title', 'Failed Jobs')
@section('content')
    @include('platform.monitoring.partials.header', ['title' => 'Failed Jobs', 'description' => 'Review failed queue jobs and carefully manage retry or removal.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.monitoring.partials.navigation')
        @include('platform.monitoring.partials.alerts')
        @unless($actionsEnabled)<div class="alert alert-warning">Retry and forget actions are disabled until Laravel's failed-job provider uses <code>database-uuids</code> with table <code>sys_failed_jobs</code> on the default database.</div>@endunless
        <div class="card"><div class="card-header"><div class="row g-2 w-100 align-items-center"><div class="col"><h3 class="card-title">Failed Job Records</h3></div><div class="col-auto"><form method="GET" class="d-flex gap-2">
            <input type="search" name="search" class="form-control" placeholder="Search UUID or ID..." value="{{ request('search') }}">
            <select name="queue" class="form-select"><option value="">All queues</option>@foreach($queueNames as $queue)<option value="{{ $queue }}" @selected(request('queue') === $queue)>{{ $queue }}</option>@endforeach</select>
            <button class="btn btn-primary">Filter</button><a class="btn" href="{{ route('platform.monitoring.failed-jobs') }}">Reset</a>
        </form></div></div></div>
        <div class="table-responsive"><table class="table table-vcenter table-striped card-table"><thead><tr><th>UUID</th><th>Connection</th><th>Queue</th><th>Failed at</th><th class="w-1">Actions</th></tr></thead><tbody>
            @forelse($jobs as $job)<tr><td><code>{{ $job->uuid }}</code></td><td>{{ $job->connection }}</td><td>{{ $job->queue }}</td><td>{{ $job->failed_at }}</td><td><div class="btn-list flex-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.monitoring.failed-jobs.show', $job->uuid) }}">Details</a>
                @if($actionsEnabled)<form method="POST" action="{{ route('platform.monitoring.failed-jobs.retry', $job->uuid) }}" onsubmit="return confirm('Retrying may repeat side effects. Confirm this job is safe to retry?')">@csrf<button class="btn btn-sm btn-outline-warning">Retry</button></form>
                <form method="POST" action="{{ route('platform.monitoring.failed-jobs.forget', $job->uuid) }}" onsubmit="return confirm('Permanently remove this failed-job record?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Forget</button></form>@endif
            </div></td></tr>
            @empty<tr><td colspan="5" class="text-center text-secondary py-5">No failed jobs found.</td></tr>@endforelse
        </tbody></table></div><div class="card-footer">{{ $jobs->links() }}</div></div>
        <p class="text-secondary small mt-3">Retrying jobs can duplicate emails, payments, or other side effects unless handlers are idempotent. Forget only after reviewing the failure.</p>
    </div></div>
@endsection
