@extends($layout)
@section('title', $article['title'])
@section('content')
@include('help.partials.header', ['heading' => $article['title'], 'subheading' => $article['subtitle']])
<div class="page-body"><div class="container-xl">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card"><div class="card-body p-4">
                <div class="mb-3"><span class="badge bg-blue-lt">{{ $article['category'] }}</span> <span class="badge bg-secondary-lt">{{ $article['audience'] }}</span></div>
                <p class="lead">{{ $article['intro'] }}</p>
                @foreach($article['sections'] as $i => $section)
                    <section class="mt-4" id="section-{{ $i }}">
                        <h2 class="border-bottom pb-2 mb-3">{{ $section['heading'] }}</h2>
                        <ol class="ps-4">
                            @foreach($section['steps'] as $step)<li class="mb-3">{{ $step }}</li>@endforeach
                        </ol>
                    </section>
                @endforeach
                <div class="alert alert-info mt-4 mb-0" role="note"><strong>Access note:</strong> This guide describes the intended workflow. Actual actions depend on your institution's enabled modules, assigned roles, branch access, and configured approvals.</div>
            </div><div class="card-footer d-print-none d-flex justify-content-between"><a href="{{ route('help.docs.index') }}" class="btn btn-outline-secondary">All guides</a><button type="button" class="btn btn-outline-primary" onclick="window.print()">Print guide</button></div></div>
        </div>
        <div class="col-lg-4 d-print-none">
            <div class="card mb-3"><div class="card-header"><h3 class="card-title">On this page</h3></div><div class="list-group list-group-flush">@foreach($article['sections'] as $i => $section)<a class="list-group-item list-group-item-action" href="#section-{{ $i }}">{{ $section['heading'] }}</a>@endforeach</div></div>
            <div class="card"><div class="card-body"><h3 class="card-title">Need more help?</h3><p class="text-secondary">Our support team can assist with access issues, technical errors and questions about system operation.</p><a href="{{ route('help.support') }}" class="btn btn-primary w-100">Contact platform support</a></div></div>
        </div>
    </div>
</div></div>
@endsection
