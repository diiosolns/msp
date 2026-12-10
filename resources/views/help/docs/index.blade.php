@extends($layout)
@section('title', 'System Documentation')
@section('content')
@include('help.partials.header', ['heading' => 'System documentation', 'subheading' => 'User manual and operational guides for every supported module.'])
<div class="page-body"><div class="container-xl">
    <div class="card mb-4"><div class="card-body"><form method="GET" action="{{ route('help.docs.index') }}" class="row g-2 align-items-end"><div class="col-md-9"><label class="form-label" for="doc-search">Search the manual</label><input class="form-control" type="search" id="doc-search" name="q" value="{{ $query }}" maxlength="120" placeholder="Enter a feature, workflow, or problem"></div><div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Search documentation</button></div></form></div></div>
    @if($query !== '')<p class="text-secondary">{{ count($results) }} guide(s) matching <strong>{{ $query }}</strong>. <a href="{{ route('help.docs.index') }}">Clear search</a></p>@endif
    @forelse(collect($results)->groupBy('category') as $category => $group)
        <h2 class="mb-3 mt-4">{{ $category }}</h2>
        <div class="row row-cards mb-4">
            @foreach($group as $topic)
            <div class="col-md-6 col-xl-4"><a href="{{ route('help.docs.show', $topic['slug']) }}" class="card card-link h-100 text-reset text-decoration-none"><div class="card-body"><div class="text-secondary small mb-2">{{ $topic['audience'] }}</div><h3 class="card-title">{{ $topic['title'] }}</h3><p class="text-secondary mb-0">{{ $topic['intro'] }}</p></div><div class="card-footer text-primary">Read guide</div></a></div>
            @endforeach
        </div>
    @empty
        <div class="empty"><div class="empty-header">No matches</div><p class="empty-title">No documentation matched your search.</p><p class="empty-subtitle text-secondary">Try another keyword or contact the platform support team.</p><div class="empty-action"><a class="btn btn-primary" href="{{ route('help.support') }}">Contact support</a></div></div>
    @endforelse
</div></div>
@endsection
