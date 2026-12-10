
@extends('layouts.marketing')

@section('title', 'Features')
@section('meta_description', 'Explore loan savings accounting and reporting features')

@section('content')
<section class="mms-hero mb-5">
    <div class="container-xl">
        <div class="row align-items-center g-5">
            <div class="col-lg-9">
                <span class="badge bg-blue-lt mb-3">PLATFORM FEATURES</span>
                <h1 class="display-4 fw-bold mb-4">One platform. Connected microfinance workflows.</h1>
                <p class="lead mms-muted mb-4">From onboarding a client to reviewing portfolio performance, work with consistent records across your institution.</p>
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
        <h2 class="h1 mb-3">Core modules</h2>
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">01</span>
                        <h3>Client management</h3>
                        <p class="mms-muted mb-0">Maintain customer profiles, identity information, guarantors, documents and client histories.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">02</span>
                        <h3>Loan lifecycle</h3>
                        <p class="mms-muted mb-0">Manage applications, approvals, disbursements, repayment schedules, collections and arrears.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">03</span>
                        <h3>Savings operations</h3>
                        <p class="mms-muted mb-0">Manage savings products, accounts, deposits, withdrawals and transaction histories.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">04</span>
                        <h3>Multi-branch operations</h3>
                        <p class="mms-muted mb-0">Give each branch its own operational workspace while maintaining institution-wide visibility.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">05</span>
                        <h3>Accounting and controls</h3>
                        <p class="mms-muted mb-0">Record journals, manage accounts and support financial oversight with audit trails.</p>
                    </div>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="card mms-card">
                    <div class="card-body p-4">
                        <span class="mms-feature-icon mb-3">06</span>
                        <h3>Reports and dashboards</h3>
                        <p class="mms-muted mb-0">Monitor portfolios, repayments, savings and branch performance from a single dashboard.</p>
                    </div>
                </article>
            </div>
        </div>
    </div>
</section>

<section class="mms-section">
    <div class="container-xl">
        <h2 class="h1 mb-3">Designed for different roles</h2>
        <p class="lead mms-muted">Support loan officers, cashiers, accountants, branch managers and institution administrators with permission-based access and workflows.</p>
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
