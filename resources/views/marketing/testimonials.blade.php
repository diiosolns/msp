
@extends('layouts.marketing')

@section('title', 'Why choose us')
@section('meta_description', 'Why institutions may choose our microfinance platform')

@section('content')
<section class="mms-hero mb-5">
    <div class="container-xl">
        <div class="row align-items-center g-5">
            <div class="col-lg-9">
                <span class="badge bg-blue-lt mb-3">WHY CHOOSE US</span>
                <h1 class="display-4 fw-bold mb-4">Built for visibility, control and everyday efficiency.</h1>
                <p class="lead mms-muted mb-4">Explore the operational benefits the platform is designed to deliver. We do not publish customer testimonials until they are verified.</p>
                <div class="d-flex flex-wrap gap-3">
                    <a class="btn btn-primary btn-lg" href="{{ route('marketing.contact') }}">Request a demo</a>
                    <a class="btn btn-outline-primary btn-lg" href="{{ route('marketing.features') }}">Explore features</a>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mms-section bg-white1 mb-5">
    <div class="container-xl">
        <h2 class="h1 mb-3">Benefits designed into the platform</h2>
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">01</span>
                        <h3>Fewer disconnected records</h3>
                        <p class="mms-muted mb-0">Work across loans, savings, accounting and clients from a common system.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">02</span>
                        <h3>Clear accountability</h3>
                        <p class="mms-muted mb-0">Use user roles, approval workflows and audit records to support oversight.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">03</span>
                        <h3>Branch-level insight</h3>
                        <p class="mms-muted mb-0">Review activity across offices without losing institution-wide perspective.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">04</span>
                        <h3>Configurable products</h3>
                        <p class="mms-muted mb-0">Manage lending and savings offerings based on your institution’s processes.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">05</span>
                        <h3>Consistent reporting</h3>
                        <p class="mms-muted mb-0">Use operational reports to track balances, transactions and portfolio trends.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">06</span>
                        <h3>Room to grow</h3>
                        <p class="mms-muted mb-0">Support multiple institutions and branches with a modular architecture.</p>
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
