@extends('layouts.marketing')

@section('title', 'Home')
@section('meta_description', 'Modern microfinance management software for lending, savings, clients, branches and financial operations.')

@section('content')
    <!-- Hero Section -->
    <header class="hero py-5">
        <div class="container-xl">
            <div class="row g-lg-5 align-items-center py-lg-5">
                <div class="col-lg-6 text-center text-lg-start">
                    <div class="hero-subheader text-primary fw-bold mb-3">
                        MICROFINANCE MANAGEMENT PLATFORM
                    </div>
                    <h1 class="hero-title display-4 fw-bold">
                        Simplify your microfinance operations.
                        <span class="text-primary">Grow with confidence.</span>
                    </h1>
                    <p class="hero-description lead text-secondary mt-4">
                        One powerful platform to manage clients, loans, savings, branches,
                        accounting and reporting. Streamline daily operations and gain
                        better visibility across your institution.
                    </p>
                    <div class="d-flex flex-wrap gap-3 mt-4 mt-lg-5 justify-content-center justify-content-lg-start">
                        <a href="{{ route('marketing.contact') }}" class="btn btn-lg btn-primary">
                            Request a Demo
                            <i class="ti ti-arrow-right ms-2"></i>
                        </a>
                        <a href="{{ route('marketing.features') }}" class="btn btn-lg btn-outline-primary">
                            Explore Features
                        </a>
                    </div>
                    <div class="d-flex flex-wrap gap-4 mt-5 justify-content-center justify-content-lg-start text-secondary">
                        <span><i class="ti ti-check text-success me-1"></i> Multi-tenant</span>
                        <span><i class="ti ti-check text-success me-1"></i> Multi-branch</span>
                        <span><i class="ti ti-check text-success me-1"></i> Role-based access</span>
                    </div>
                </div>

                <!-- Dashboard Preview -->
                <div class="col-lg-6 mt-5 mt-lg-0">
                    <div class="card shadow-lg border-0">
                        <div class="card-header bg-white1">
                            <div class="d-flex align-items-center w-100">
                                <span class="avatar bg-primary-lt text-primary me-3">
                                    <i class="ti ti-layout-dashboard"></i>
                                </span>
                                <div>
                                    <h3 class="card-title mb-0">Institution Overview</h3>
                                    <div class="text-secondary small">Illustrative dashboard preview</div>
                                </div>
                                <span class="badge bg-green-lt ms-auto">Demo</span>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 mb-4">
                                <div class="col-6">
                                    <div class="card bg-primary-lt border-0">
                                        <div class="card-body p-3">
                                            <div class="text-secondary small">Active Clients</div>
                                            <div class="h2 mb-1">1,248</div>
                                            <span class="text-primary small">
                                                <i class="ti ti-users me-1"></i> Client portfolio
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="card bg-green-lt border-0">
                                        <div class="card-body p-3">
                                            <div class="text-secondary small">Active Loans</div>
                                            <div class="h2 mb-1">864</div>
                                            <span class="text-success small">
                                                <i class="ti ti-cash me-1"></i> Loan portfolio
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="card bg-azure-lt border-0">
                                        <div class="card-body p-3">
                                            <div class="text-secondary small">Total Savings</div>
                                            <div class="h2 mb-1">TZS 84M</div>
                                            <span class="text-primary small">
                                                <i class="ti ti-wallet me-1"></i> Savings balance
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="card bg-orange-lt border-0">
                                        <div class="card-body p-3">
                                            <div class="text-secondary small">Branches</div>
                                            <div class="h2 mb-1">12</div>
                                            <span class="text-secondary small">
                                                <i class="ti ti-building me-1"></i> Operating locations
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h4 class="mb-0">Loan Portfolio Overview</h4>
                                <span class="badge bg-primary-lt">Illustration</span>
                            </div>
                            <div class="mb-3">
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="text-secondary">Performing Loans</span>
                                    <span class="fw-semibold">85%</span>
                                </div>
                                <div class="progress progress-sm">
                                    <div class="progress-bar bg-success" style="width: 85%"></div>
                                </div>
                            </div>
                            <div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="text-secondary">Portfolio at Risk</span>
                                    <span class="fw-semibold">15%</span>
                                </div>
                                <div class="progress progress-sm">
                                    <div class="progress-bar bg-warning" style="width: 15%"></div>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer bg-white1 text-secondary small">
                            <i class="ti ti-info-circle me-1"></i>
                            Sample data for demonstration purposes only.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Platform Benefits -->
    <section class="section section-light py-5">
        <div class="container-xl">
            <div class="row g-4 text-center">
                <div class="col-md-4">
                    <div class="mb-3 text-primary">
                        <i class="ti ti-building-bank fs-1"></i>
                    </div>
                    <h3 class="h3">Centralized Operations</h3>
                    <p class="text-secondary mb-0">
                        Manage your institution, branches and operational activities from one platform.
                    </p>
                </div>
                <div class="col-md-4">
                    <div class="mb-3 text-primary">
                        <i class="ti ti-shield-lock fs-1"></i>
                    </div>
                    <h3 class="h3">Access & Control</h3>
                    <p class="text-secondary mb-0">
                        Organize responsibilities using user roles, permissions and audit records.
                    </p>
                </div>
                <div class="col-md-4">
                    <div class="mb-3 text-primary">
                        <i class="ti ti-chart-bar fs-1"></i>
                    </div>
                    <h3 class="h3">Better Visibility</h3>
                    <p class="text-secondary mb-0">
                        Monitor lending, savings, collections and branch performance with connected reports.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="section py-5">
        <div class="container-xl">
            <div class="section-header text-center mb-5">
                <div class="text-primary fw-bold mb-2">PLATFORM FEATURES</div>
                <h2 class="section-title display-6 fw-bold">Everything you need to run your institution</h2>
                <p class="section-description lead text-secondary">
                    Integrated modules designed to simplify microfinance operations,
                    reduce manual processes and improve operational efficiency.
                </p>
            </div>
            @php
                $features = [
                    ['icon' => 'users', 'title' => 'Client Management', 'description' => 'Manage client profiles, identification details, guarantors, documents and transaction histories.'],
                    ['icon' => 'cash-banknote', 'title' => 'Loan Management', 'description' => 'Handle loan applications, approvals, disbursements, repayment schedules and collections.'],
                    ['icon' => 'wallet', 'title' => 'Savings Management', 'description' => 'Manage savings products, customer accounts, deposits, withdrawals and balances.'],
                    ['icon' => 'building', 'title' => 'Branch Management', 'description' => 'Coordinate multiple branches while maintaining centralized institutional oversight.'],
                    ['icon' => 'calculator', 'title' => 'Accounting & Finance', 'description' => 'Support journal entries, account management, financial controls and reconciliation.'],
                    ['icon' => 'chart-pie', 'title' => 'Reports & Analytics', 'description' => 'Monitor portfolio performance, repayments, savings, arrears and financial indicators.'],
                    ['icon' => 'user-shield', 'title' => 'Users & Permissions', 'description' => 'Manage staff accounts, access permissions and role-based responsibilities.'],
                    ['icon' => 'file-invoice', 'title' => 'Transaction Management', 'description' => 'Track financial transactions and maintain organized operational records.'],
                    ['icon' => 'history', 'title' => 'Audit & Compliance', 'description' => 'Maintain activity histories and support institutional accountability and oversight.'],
                ];
            @endphp
            <div class="row g-4">
                @foreach($features as $feature)
                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100 border-0 shadow-sm">
                            <div class="card-body p-4">
                                <span class="avatar avatar-lg bg-primary-lt text-primary mb-4">
                                    <i class="ti ti-{{ $feature['icon'] }} fs-2"></i>
                                </span>
                                <h3 class="h3 mb-3">{{ $feature['title'] }}</h3>
                                <p class="text-secondary mb-0">{{ $feature['description'] }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="text-center mt-5">
                <a href="{{ route('marketing.features') }}" class="btn btn-outline-primary btn-lg">
                    View All Features <i class="ti ti-arrow-right ms-2"></i>
                </a>
            </div>
        </div>
    </section>

    <!-- How It Works -->
    <section class="section section-light py-5">
        <div class="container-xl">
            <div class="section-header text-center mb-5">
                <div class="text-primary fw-bold mb-2">HOW IT WORKS</div>
                <h2 class="section-title display-6 fw-bold">Get your institution organized in three steps</h2>
                <p class="section-description lead text-secondary">
                    From initial configuration to everyday financial operations.
                </p>
            </div>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="text-center px-lg-3">
                        <span class="avatar avatar-xl bg-primary-lt text-primary rounded-circle mb-4">
                            <i class="ti ti-settings fs-1"></i>
                        </span>
                        <div class="text-primary fw-bold mb-2">STEP 01</div>
                        <h3>Configure Your Institution</h3>
                        <p class="text-secondary">
                            Set up branches, staff accounts, permissions, financial products and operational settings.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-center px-lg-3">
                        <span class="avatar avatar-xl bg-primary-lt text-primary rounded-circle mb-4">
                            <i class="ti ti-arrows-exchange fs-1"></i>
                        </span>
                        <div class="text-primary fw-bold mb-2">STEP 02</div>
                        <h3>Manage Daily Operations</h3>
                        <p class="text-secondary">
                            Register clients, process loans, receive repayments and manage savings transactions.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-center px-lg-3">
                        <span class="avatar avatar-xl bg-primary-lt text-primary rounded-circle mb-4">
                            <i class="ti ti-chart-line fs-1"></i>
                        </span>
                        <div class="text-primary fw-bold mb-2">STEP 03</div>
                        <h3>Monitor & Grow</h3>
                        <p class="text-secondary">
                            Review dashboards, track portfolio performance and make informed operational decisions.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Multi-Tenant Section -->
    <section class="section py-5">
        <div class="container-xl">
            <div class="row align-items-center g-5">
                <div class="col-lg-6">
                    <div class="text-primary fw-bold mb-2">BUILT FOR MODERN MICROFINANCE</div>
                    <h2 class="display-6 fw-bold mb-4">One platform. Multiple branches. Complete visibility.</h2>
                    <p class="lead text-secondary mb-4">
                        Whether you operate from a single location or manage several branches,
                        the platform provides a structured environment for your financial operations.
                    </p>
                    <div class="space-y-3">
                        <div class="d-flex align-items-start gap-3">
                            <span class="avatar bg-green-lt text-success">
                                <i class="ti ti-check"></i>
                            </span>
                            <div>
                                <h4 class="mb-1">Multi-Tenant Architecture</h4>
                                <p class="text-secondary mb-0">Separate institutional workspaces with tenant-aware data management.</p>
                            </div>
                        </div>
                        <div class="d-flex align-items-start gap-3">
                            <span class="avatar bg-green-lt text-success">
                                <i class="ti ti-check"></i>
                            </span>
                            <div>
                                <h4 class="mb-1">Centralized Branch Oversight</h4>
                                <p class="text-secondary mb-0">Coordinate branch activities and review institution-wide performance.</p>
                            </div>
                        </div>
                        <div class="d-flex align-items-start gap-3">
                            <span class="avatar bg-green-lt text-success">
                                <i class="ti ti-check"></i>
                            </span>
                            <div>
                                <h4 class="mb-1">Flexible User Management</h4>
                                <p class="text-secondary mb-0">Assign responsibilities and control access based on staff roles.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header">
                            <h3 class="card-title">Institution Structure</h3>
                        </div>
                        <div class="card-body p-4">
                            <div class="text-center mb-4">
                                <span class="avatar avatar-xl bg-primary-lt text-primary mb-2">
                                    <i class="ti ti-building-bank fs-1"></i>
                                </span>
                                <h3 class="mb-1">Your Institution</h3>
                                <span class="text-secondary">Central Administration</span>
                            </div>
                            <div class="row g-3 text-center">
                                @foreach(['Head Office', 'Branch A', 'Branch B'] as $branch)
                                    <div class="col-4">
                                        <div class="card bg-primary-lt border-0 h-100">
                                            <div class="card-body p-2 py-3">
                                                <i class="ti ti-building fs-2 text-primary mb-2"></i>
                                                <div class="fw-semibold small">{{ $branch }}</div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="text-center text-secondary mt-4 small">
                                <i class="ti ti-sitemap me-1"></i>
                                Centralized management with branch-level operations
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FAQ Section -->
    <section class="section section-light py-5">
        <div class="container-xl">
            <div class="row g-xl-5">
                <div class="col-lg-4">
                    <div class="section-header text-start mb-4">
                        <div class="text-primary fw-bold mb-2">FREQUENTLY ASKED QUESTIONS</div>
                        <h2 class="section-title display-6 fw-bold">Have questions?</h2>
                        <p class="section-description text-secondary">
                            Find answers to common questions about the microfinance management platform.
                        </p>
                        <a href="{{ route('marketing.contact') }}" class="btn btn-outline-primary mt-3">
                            Contact Our Team
                        </a>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="accordion" id="homeFaq">
                        @php
                            $faqs = [
                                ['question' => 'What is the Microfinance Management Platform?', 'answer' => 'It is an integrated software platform designed to manage clients, loans, savings, branches, accounting and reporting within microfinance institutions.'],
                                ['question' => 'Can the platform support multiple branches?', 'answer' => 'The platform is designed for multi-branch operations, allowing institutions to manage branch activities while maintaining centralized oversight.'],
                                ['question' => 'Can different institutions use the platform?', 'answer' => 'Yes. The multi-tenant architecture is designed to support separate institutional workspaces with tenant-aware data management.'],
                                ['question' => 'Does the platform support different user roles?', 'answer' => 'The platform is designed to support role-based permissions for administrators, managers, loan officers, accountants and other authorized staff.'],
                                ['question' => 'How can I request a demonstration?', 'answer' => 'You can contact our team through the Request a Demo page to discuss your institution and the modules you need.'],
                            ];
                        @endphp
                        @foreach($faqs as $index => $faq)
                            <div class="accordion-item">
                                <h3 class="accordion-header" id="faqHeading{{ $index }}">
                                    <button class="accordion-button {{ $index !== 0 ? 'collapsed' : '' }}" type="button"
                                            data-bs-toggle="collapse" data-bs-target="#faqCollapse{{ $index }}"
                                            aria-expanded="{{ $index === 0 ? 'true' : 'false' }}"
                                            aria-controls="faqCollapse{{ $index }}">
                                        {{ $faq['question'] }}
                                    </button>
                                </h3>
                                <div id="faqCollapse{{ $index }}" class="accordion-collapse collapse {{ $index === 0 ? 'show' : '' }}"
                                     aria-labelledby="faqHeading{{ $index }}" data-bs-parent="#homeFaq">
                                    <div class="accordion-body text-secondary">{{ $faq['answer'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Final Call to Action -->
    <section class="section py-5">
        <div class="container-xl">
            <div class="card bg-primary text-white border-0 overflow-hidden">
                <div class="card-body p-4 p-lg-5">
                    <div class="row align-items-center g-4">
                        <div class="col-lg-8">
                            <h2 class="display-6 fw-bold text-white mb-3">
                                Ready to modernize your microfinance operations?
                            </h2>
                            <p class="lead text-white mb-0 opacity-75">
                                Discover how a connected management platform can help your institution
                                simplify operations, improve oversight and support growth.
                            </p>
                        </div>
                        <div class="col-lg-4 text-lg-end">
                            <a href="{{ route('marketing.contact') }}" class="btn btn-light btn-lg">
                                Request a Demo <i class="ti ti-arrow-right ms-2"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
