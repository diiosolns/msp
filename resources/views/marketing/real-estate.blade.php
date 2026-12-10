
@extends('layouts.marketing')

@section('title', 'Solutions')
@section('meta_description', 'Solutions for lenders and savings institutions')

@section('content')
<section class="mms-hero mb-5">
    <div class="container-xl">
        <div class="row align-items-center g-5">
            <div class="col-lg-9">
                <span class="badge bg-blue-lt mb-3">SOLUTIONS</span>
                <h1 class="display-4 fw-bold mb-4">Flexible tools for different microfinance operating models.</h1>
                <p class="lead mms-muted mb-4">Configure products, teams and branches around your institution’s lending and savings activities.</p>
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
        <h2 class="h1 mb-3">Who the platform supports</h2>
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">01</span>
                        <h3>Microfinance institutions</h3>
                        <p class="mms-muted mb-0">Coordinate lending operations, client records, collections and reporting.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">02</span>
                        <h3>Savings and lending groups</h3>
                        <p class="mms-muted mb-0">Organize savings accounts, member records and loan repayment activities.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">03</span>
                        <h3>Multi-branch lenders</h3>
                        <p class="mms-muted mb-0">Standardize operations while giving branch teams the visibility they need.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">04</span>
                        <h3>Loan servicing teams</h3>
                        <p class="mms-muted mb-0">Track due installments, outstanding balances and repayment activity.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">05</span>
                        <h3>Finance departments</h3>
                        <p class="mms-muted mb-0">Support bookkeeping, journal workflows and financial reporting.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">06</span>
                        <h3>Platform operators</h3>
                        <p class="mms-muted mb-0">Administer multiple subscribing institutions from a central platform.</p>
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
