
@extends('layouts.marketing')

@section('title', 'About')
@section('meta_description', 'Learn about the microfinance platform')

@section('content')
<section class="mms-hero mb-5">
    <div class="container-xl">
        <div class="row align-items-center g-5">
            <div class="col-lg-9">
                <span class="badge bg-blue-lt mb-3">ABOUT THE PLATFORM</span>
                <h1 class="display-4 fw-bold mb-4">Purpose-built for modern microfinance operations.</h1>
                <p class="lead mms-muted mb-4">Microfinance SaaS Platform brings essential institutional processes together in a clear, structured and scalable application.</p>
                <div class="d-flex flex-wrap gap-3 mb-5">
                    <a class="btn btn-primary btn-lg" href="{{ route('marketing.contact') }}">Request a demo</a>
                    <a class="btn btn-outline-primary btn-lg" href="{{ route('marketing.features') }}">Explore features</a>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mms-section mb-5 bg-white1">
    <div class="container-xl">
        <h2 class="h1 mb-3">What we are building</h2>
        <p class="lead mms-muted">A shared platform that supports multiple independent institutions, each with its own users, branches, customers and financial records. The system is designed around operational accountability, traceability and efficient service delivery.</p>
    </div>
</section>

<section class="mms-section">
    <div class="container-xl">
        <h2 class="h1 mb-3">Our design principles</h2>
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">01</span>
                        <h3>Institution isolation</h3>
                        <p class="mms-muted mb-0">Tenant-aware access helps separate data between participating institutions.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">02</span>
                        <h3>Operational clarity</h3>
                        <p class="mms-muted mb-0">Role-based workspaces help staff focus on the tasks relevant to them.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">03</span>
                        <h3>Financial discipline</h3>
                        <p class="mms-muted mb-0">Approval steps, audit logs and transaction workflows support better internal controls.</p>
                    </div>
                </article>
            </div>
        </div>
    </div>
</section>

<section class="mms-section">
    <div class="container-xl">
        <div class="mms-callout">
            <div class="row align-items-center g-3">
                <div class="col-lg-8">
                    <h2 class="text-white">Bring your microfinance operations into one place</h2>
                    <p class="text-secondary mb-0">Tell us about your institution and the modules you need.</p>
                </div>
                <div class="col-lg-4 text-lg-end">
                    <a href="{{ route('marketing.contact') }}" class="btn btn-light btn-lg">Talk to our team</a>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
