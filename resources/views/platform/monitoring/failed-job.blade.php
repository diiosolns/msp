@extends('layouts.platform')
@section('title', 'Failed Job Details')
@section('content')
    @include('platform.monitoring.partials.header', ['title' => 'Failed Job Details', 'description' => 'Metadata only. Raw exception traces and payloads are withheld to protect secrets.'])
    <div class="page-body"><div class="container-xl">@include('platform.monitoring.partials.navigation')
        <div class="card"><div class="card-header"><h3 class="card-title">Job {{ $job->id }}</h3></div><div class="card-body"><dl class="row">
            <dt class="col-sm-3">UUID</dt><dd class="col-sm-9"><code>{{ $job->uuid }}</code></dd>
            <dt class="col-sm-3">Connection</dt><dd class="col-sm-9">{{ $job->connection }}</dd>
            <dt class="col-sm-3">Queue</dt><dd class="col-sm-9">{{ $job->queue }}</dd>
            <dt class="col-sm-3">Failed at</dt><dd class="col-sm-9">{{ $job->failed_at }}</dd>
            <dt class="col-sm-3">Exception</dt><dd class="col-sm-9">Stored (details restricted)</dd>
            <dt class="col-sm-3">Payload</dt><dd class="col-sm-9">Stored (details restricted)</dd>
        </dl><a class="btn btn-outline-primary" href="{{ route('platform.monitoring.failed-jobs') }}">Back to failed jobs</a></div></div>
    </div></div>
@endsection
