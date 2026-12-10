@extends('layouts.marketing')
@section('title', 'Pricing')
@section('meta_description', 'Flexible microfinance software pricing')

@section('content')

<!-- Pricing Hero -->
<section class="mms-hero mb-5">
    <div class="container-xl">
        <div class="row align-items-center g-5">
            <div class="col-lg-9">
                <span class="badge bg-blue-lt mb-3">PRICING</span>
                <h1 class="display-4 fw-bold mb-4">Pricing that fits your institution.</h1>
                <p class="lead mms-muted mb-4">
                    Choose a deployment and subscription arrangement based on your branches,
                    users, modules and operational requirements.
                </p>
                <div class="d-flex flex-wrap gap-3 mb-5">
                    <a href="{{ route('marketing.contact') }}" class="btn btn-primary btn-lg">Request a demo</a>
                    <a href="{{ route('marketing.features') }}" class="btn btn-outline-primary btn-lg">Explore features</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Pricing Plans -->
<section class="mms-section bg-whit1 mb-5">
    <div class="container-xl">
        <h2 class="h1 mb-3">Talk to us about the right plan</h2>
        <div class="row g-4">
            <!-- Growing Institution -->
            <div class="col-md-6">
                <div class="card mms-card">
                    <div class="card-body p-4">
                        <h3>Growing Institution</h3>
                        <p class="mms-muted">For teams centralizing client, loan and savings operations.</p>
                        <h2>Custom quote</h2>
                        <ul>
                            <li>Client and loan management</li>
                            <li>Savings operations</li>
                            <li>Reports and user roles</li>
                        </ul>
                        <a href="{{ route('marketing.contact') }}" class="btn btn-outline-primary">Request pricing</a>
                    </div>
                </div>
            </div>
            <!-- Multi-Branch Institution -->
            <div class="col-md-6">
                <div class="card mms-card">
                    <div class="card-body p-4">
                        <h3>Multi-Branch Institution</h3>
                        <p class="mms-muted">For institutions needing branch-level controls and expanded reporting.</p>
                        <h2>Custom quote</h2>
                        <ul>
                            <li>Multi-branch administration</li>
                            <li>Accounting and reconciliation workflows</li>
                            <li>Institution-wide monitoring</li>
                        </ul>
                        <a href="{{ route('marketing.contact') }}" class="btn btn-primary">Discuss requirements</a>
                    </div>
                </div>
            </div>
        </div>
        <p class="mms-muted mt-4">
            Pricing is illustrative of package scope only.
            No subscription prices or availability commitments are published yet.
        </p>
    </div>
</section>

<!-- Call to Action -->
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

<!-- FAQ -->
<section class="section section-light">
  <div class="container">
    <div class="section-header">
      <h2 class="section-title">Frequently Asked Questions</h2>
      <p class="text-secondary">
        Find answers to common questions about our microfinance
        management platform, features, security, and subscriptions.
      </p>
    </div>
    <div class="row g-lg-4">
      <!-- FAQ 1 -->
      <div class="col-md-4 prose">
        <h3 class="h2">What is the Microfinance Management Platform?</h3>
        <p class="text-secondary">
          Our platform is a cloud-based Software as a Service (SaaS)
          solution designed to help microfinance institutions,
          lending companies, SACCOs, and other financial service
          providers manage their daily operations. It centralizes
          customer management, loan processing, repayments,
          savings, financial transactions, and reporting in
          one secure system.
        </p>
      </div>

      <!-- FAQ 2 -->
      <div class="col-md-4 prose">
        <h3 class="h2">Can I manage multiple branches?</h3>
        <p class="text-secondary">
          Yes. The platform supports multi-branch operations,
          allowing institutions to manage multiple branches
          under a single account. Administrators can monitor
          branch performance, assign staff, manage customers,
          and generate branch-specific or consolidated reports
          from a centralized dashboard.
        </p>
      </div>

      <!-- FAQ 3 -->
      <div class="col-md-4 prose">
        <h3 class="h2">How does loan management work?</h3>
        <p class="text-secondary">
          The platform simplifies the entire loan lifecycle,
          from application and approval to disbursement,
          repayment tracking, and closure. Institutions can
          configure loan products, interest rates, repayment
          schedules, penalties, and approval workflows
          according to their lending policies.
        </p>
      </div>

      <!-- FAQ 4 -->
      <div class="col-md-4 prose">
        <h3 class="h2">Is my institution's data secure?</h3>
        <p class="text-secondary">
          The platform is designed with data security and
          privacy in mind. Each institution operates within
          its own isolated workspace, with role-based access
          controls to restrict access to authorized users.
          Security measures can include encrypted connections,
          audit logs, and regular data backups.
        </p>
      </div>

      <!-- FAQ 5 -->
      <div class="col-md-4 prose">
        <h3 class="h2">Does the platform support savings management?</h3>
        <p class="text-secondary">
          Yes. Institutions can manage customer savings accounts,
          deposits, withdrawals, account balances, and transaction
          histories. The platform supports configurable savings
          products to accommodate different institutional
          policies and customer requirements.
        </p>
      </div>

      <!-- FAQ 6 -->
      <div class="col-md-4 prose">
        <h3 class="h2">How does the subscription and pricing work?</h3>
        <p class="text-secondary">
          The platform operates on a subscription-based model,
          allowing institutions to select a plan that matches
          their operational needs. Subscription options may
          vary based on features, number of users, branches,
          and other service requirements. Institutions can
          upgrade their plans as their operations grow.
        </p>
      </div>

      <!-- FAQ 7 -->
      <div class="col-md-4 prose">
        <h3 class="h2">Can I control staff access and permissions?</h3>
        <p class="text-secondary">
          Yes. Administrators can create staff accounts,
          assign roles, and configure permissions based on
          responsibilities. This helps ensure that employees
          access only the modules and information relevant
          to their assigned duties.
        </p>
      </div>

      <!-- FAQ 8 -->
      <div class="col-md-4 prose">
        <h3 class="h2">Can I generate financial and operational reports?</h3>
        <p class="text-secondary">
          Yes. The platform provides reporting capabilities
          for loan portfolios, repayments, outstanding balances,
          overdue loans, savings, collections, and branch
          performance. These reports help institutions monitor
          operations and make informed financial decisions.
        </p>
      </div>

      <!-- FAQ 9 -->
      <div class="col-md-4 prose">
        <h3 class="h2">Do I need to install any software?</h3>
        <p class="text-secondary">
          No installation is required. The platform is
          web-based and can be accessed through a modern
          internet browser on a desktop, laptop, tablet,
          or smartphone. Your team can securely access
          the system from different locations with an
          internet connection.
        </p>
      </div>
    </div>
  </div>
</section>

@endsection
