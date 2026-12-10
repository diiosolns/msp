
@extends('layouts.marketing')

@section('title', 'Contact Us')
@section('meta_description', 'Contact Microfinance Cloud for enquiries, technical support, and platform demonstrations.')

@section('content')
<section class="mms-hero mb-5">
    <div class="container-xl">
        <div class="row align-items-center g-4">
            <div class="col-lg-9">
                <span class="badge bg-blue-lt mb-3">CONTACT US</span>
                <h1 class="display-4 fw-bold mb-3">Let's talk about your institution's needs.</h1>
                <p class="lead mms-muted mb-4">Have questions about Microfinance Cloud? Our team is ready to help you explore the platform, request a demonstration, or get technical assistance.</p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="#contact-form" class="btn btn-primary btn-lg">
                        <i class="ti ti-message-circle me-2"></i>Send an enquiry
                    </a>
                    <a href="{{ route('marketing.features') }}" class="btn btn-outline-primary btn-lg">
                        <i class="ti ti-layout-grid me-2"></i>Explore features
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mms-section mb-5">
    <div class="container-xl">
        <div class="row g-4">
            <div class="col-lg-8" id="contact-form">
                <div class="card mms-card h-100">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title mb-1">Send us a message</h2>
                            <div class="text-secondary">Complete the form below and our team will review your enquiry.</div>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        @if(session('success'))
                            <div class="alert alert-success alert-dismissible" role="alert">
                                <div class="d-flex">
                                    <i class="ti ti-circle-check me-2 fs-2"></i>
                                    <div>{{ session('success') }}</div>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif

                        @if($errors->any())
                            <div class="alert alert-danger" role="alert">
                                <i class="ti ti-alert-circle me-2"></i>Please correct the highlighted fields and try again.
                            </div>
                        @endif

                        <form action="{{ route('marketing.contact.submit') }}" method="POST">
                            @csrf
                            <div class="d-none" aria-hidden="true">
                                <label for="website">Leave this field blank</label>
                                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="name" class="form-label required">Full name</label>
                                    <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" placeholder="Enter your full name" autocomplete="name" maxlength="120" required>
                                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="email" class="form-label required">Email address</label>
                                    <input type="email" id="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}" placeholder="name@institution.com" autocomplete="email" maxlength="255" required>
                                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="phone" class="form-label">Phone number</label>
                                    <input type="tel" id="phone" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone') }}" placeholder="+255 7XX XXX XXX" autocomplete="tel" maxlength="30">
                                    @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="institution" class="form-label">Institution / Organization</label>
                                    <input type="text" id="institution" name="institution" class="form-control @error('institution') is-invalid @enderror" value="{{ old('institution') }}" placeholder="Institution name" maxlength="150">
                                    @error('institution') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    <label for="subject" class="form-label required">Enquiry type</label>
                                    <select id="subject" name="subject" class="form-select @error('subject') is-invalid @enderror" required>
                                        <option value="">Select enquiry type</option>
                                        @foreach(['Demo Request' => 'Request a demonstration', 'General Enquiry' => 'General enquiry', 'Technical Support' => 'Technical support', 'Pricing and Subscription' => 'Pricing and subscription', 'Partnership' => 'Partnership opportunity', 'Other' => 'Other enquiry'] as $value => $label)
                                            <option value="{{ $value }}" @selected(old('subject') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('subject') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    <label for="message" class="form-label required">Your message</label>
                                    <textarea id="message" name="message" rows="6" class="form-control @error('message') is-invalid @enderror" placeholder="Tell us how we can assist you..." minlength="10" maxlength="5000" required>{{ old('message') }}</textarea>
                                    @error('message') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                                        <span class="text-secondary small"><i class="ti ti-lock me-1"></i>Your information will be used to respond to your enquiry.</span>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="ti ti-send me-2"></i>Send message
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card mms-card mb-4">
                    <div class="card-header">
                        <h2 class="card-title">Contact information</h2>
                    </div>
                    <div class="card-body">
                        <div class="d-flex align-items-start gap-3 mb-4">
                            <span class="avatar bg-blue-lt text-blue"><i class="ti ti-mail fs-2"></i></span>
                            <div>
                                <div class="fw-semibold mb-1">Email support</div>
                                <a href="mailto:support@msp.nyzibit.pw" class="text-decoration-none text-break">support@msp.nyzibit.pw</a>
                                <div class="text-secondary small mt-1">General enquiries and assistance</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-start gap-3 mb-4">
                            <span class="avatar bg-green-lt text-green"><i class="ti ti-phone fs-2"></i></span>
                            <div>
                                <div class="fw-semibold mb-1">Call us</div>
                                <a href="tel:+255752194092" class="text-decoration-none">+255 752 194 092</a>
                                <div class="text-secondary small mt-1">For direct enquiries</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-start gap-3">
                            <span class="avatar bg-purple-lt text-purple"><i class="ti ti-map-pin fs-2"></i></span>
                            <div>
                                <div class="fw-semibold mb-1">Our location</div>
                                <div>Dar es Salaam, Tanzania</div>
                                <div class="text-secondary small mt-1">United Republic of Tanzania</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mms-card mb-4">
                    <div class="card-body p-4">
                        <span class="avatar bg-blue-lt text-blue mb-3"><i class="ti ti-calendar-event fs-2"></i></span>
                        <h3 class="mb-2">Request a platform demo</h3>
                        <p class="text-secondary">Discover how Microfinance Cloud can simplify loan management, savings, accounting, reporting, and branch operations.</p>
                        <a href="#contact-form" class="btn btn-outline-primary w-100">Request a demonstration</a>
                    </div>
                </div>

                <div class="card mms-card">
                    <div class="card-body p-4">
                        <h3 class="mb-2">Need technical assistance?</h3>
                        <p class="text-secondary mb-3">For platform-related questions, account assistance, or technical issues, contact our support team.</p>
                        <a href="mailto:support@msp.nyzibit.pw?subject=Technical%20Support" class="btn btn-outline-secondary w-100">
                            <i class="ti ti-headset me-2"></i>Contact support
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
