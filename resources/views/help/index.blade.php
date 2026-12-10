@extends($layout)
@section('title', 'Help Centre')
@section('content')
@include('help.partials.header', ['heading' => 'Help centre', 'subheading' => 'Product guidance, step-by-step instructions and platform support.'])
<div class="page-body"><div class="container-xl">
    <div class="card mb-4 bg-primary-lt border-0">
        <div class="card-body py-4">
            <div class="row align-items-center g-3">
                <div class="col-lg-8">
                    <h2 class="mb-2">How can we help you?</h2>
                    <p class="text-secondary mb-3">Search the user manual for help with lending, savings, accounting, permissions and reports.</p>
                    <form action="{{ route('help.docs.index') }}" method="GET" class="input-group input-group-lg">
                        <input type="search" name="q" class="form-control" placeholder="Search documentation (e.g. loan approvals)" aria-label="Search documentation" maxlength="120" required>
                        <button class="btn btn-primary" type="submit">Search guides</button>
                    </form>
                </div>
                <div class="col-lg-4 text-lg-end"><span class="badge bg-blue-lt fs-4">{{ count($topics) }} user guides</span></div>
            </div>
        </div>
    </div>
    <div class="row row-cards mb-4">
        <div class="col-md-4"><a href="{{ route('help.docs.index') }}" class="card card-link h-100 text-reset text-decoration-none"><div class="card-body"><div class="mb-2"><span class="avatar bg-blue-lt text-blue">01</span></div><h3 class="card-title">User documentation</h3><p class="text-secondary mb-0">Browse all system features and operational procedures.</p></div></a></div>
        <div class="col-md-4"><a href="{{ route('help.docs.show', 'users-and-access') }}" class="card card-link h-100 text-reset text-decoration-none"><div class="card-body"><div class="mb-2"><span class="avatar bg-purple-lt text-purple">02</span></div><h3 class="card-title">Roles & access</h3><p class="text-secondary mb-0">Understand owner, branch, employee and approval access.</p></div></a></div>
        <div class="col-md-4"><a href="{{ route('help.support') }}" class="card card-link h-100 text-reset text-decoration-none"><div class="card-body"><div class="mb-2"><span class="avatar bg-green-lt text-green">03</span></div><h3 class="card-title">Platform support</h3><p class="text-secondary mb-0">Contact platform administrators by email or WhatsApp.</p></div></a></div>
    </div>
    <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="mb-0">Explore the system</h2><a href="{{ route('help.docs.index') }}">View all guides</a></div>
    <div class="row row-cards">
        @foreach(collect($topics)->groupBy('category') as $category => $group)
        <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header"><h3 class="card-title">{{ $category }}</h3><span class="badge bg-secondary-lt ms-auto">{{ $group->count() }}</span></div><div class="list-group list-group-flush">
            @foreach($group as $topic)
            <a class="list-group-item list-group-item-action" href="{{ route('help.docs.show', $topic['slug']) }}"><div class="fw-medium">{{ $topic['title'] }}</div><div class="small text-secondary">{{ $topic['subtitle'] }}</div></a>
            @endforeach
        </div></div></div>
        @endforeach
    </div>
</div></div>
@endsection
