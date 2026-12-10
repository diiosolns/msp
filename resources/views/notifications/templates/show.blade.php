@extends('layouts.app')
@section('title','Template Details')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><div class="row align-items-center"><div class="col"><h2 class="page-title">{{ $template->code }}</h2></div><div class="col-auto"><a class="btn btn-primary" href="{{ route('notifications.templates.edit',$template->id) }}">Edit template</a></div></div></div>
@include('notifications.partials.navigation') @include('notifications.partials.alerts')
<div class="card"><div class="card-header"><h3 class="card-title">Template details</h3></div><div class="card-body"><div class="datagrid">
<div class="datagrid-item"><div class="datagrid-title">Channel</div><div class="datagrid-content">{{ strtoupper($template->channel) }}</div></div>
<div class="datagrid-item"><div class="datagrid-title">Locale</div><div class="datagrid-content">{{ $template->locale }}</div></div>
<div class="datagrid-item"><div class="datagrid-title">Status</div><div class="datagrid-content">{{ $template->enabled?'Enabled':'Disabled' }}</div></div>
<div class="datagrid-item"><div class="datagrid-title">Variables</div><div class="datagrid-content"><code>{{ $template->variables?:'[]' }}</code></div></div>
</div><hr><h4>Subject</h4><p>{{ $template->subject?:'—' }}</p><h4>Body</h4><pre class="bg-light p-3 rounded" style="white-space:pre-wrap">{{ $template->body }}</pre></div></div></div></div>
@endsection
