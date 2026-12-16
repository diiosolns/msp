@extends($layout)
@section('title', 'Platform Support')
@section('content')
@include('help.partials.header', ['heading' => 'Platform support', 'subheading' => 'Reach the platform administration team for assistance.'])
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->support->has('support'))<div class="alert alert-danger" role="alert">{{ $errors->support->first('support') }}</div>@endif
    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card mb-3"><div class="card-header"><h3 class="card-title">Send an email to support</h3></div><div class="card-body">
                <p class="text-secondary">Submit a support request using your signed-in account. The message is delivered to the configured platform support mailbox.</p>
                @if($support['email'])
                    <form action="{{ route('help.support.send') }}" method="POST">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Your name</label><input class="form-control" value="{{ auth()->user()->name }}" readonly></div>
                            <div class="col-md-6"><label class="form-label">Your email</label><input class="form-control" value="{{ auth()->user()->email }}" readonly></div>
                            <div class="col-md-5"><label class="form-label required" for="support-category">Category</label><select id="support-category" class="form-select @error('category', 'support') is-invalid @enderror" name="category" required>
                                <option value="">Select a category</option>
                                @foreach(['account'=>'Account', 'access'=>'Roles and access', 'loans'=>'Loans', 'savings'=>'Savings', 'payments'=>'Payments', 'reports'=>'Reports and exports', 'billing'=>'Subscription and billing', 'technical'=>'Technical issue', 'other'=>'Other'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>@error('category', 'support')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="col-md-7"><label class="form-label required" for="support-subject">Subject</label><input placeholder="e.g. Cannot post a loan repayment" id="support-subject" name="subject" class="form-control @error('subject', 'support') is-invalid @enderror" value="{{ old('subject') }}" maxlength="150" required>@error('subject', 'support')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="col-12"><label class="form-label required" for="support-message">Describe the issue</label><textarea id="support-message" name="message" rows="7" minlength="15" maxlength="5000" class="form-control @error('message', 'support') is-invalid @enderror" placeholder="Include the module, what you expected, what happened, and any non-sensitive error details." required>{{ old('message') }}</textarea>@error('message', 'support')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-hint">Do not include passwords, OTPs, secret API keys or client identification numbers.</div></div>
                            <div class="col-12 d-flex gap-2 align-items-center"><button type="submit" class="btn btn-primary">Send support email</button><span class="text-secondary small">Recipient: {{ $support['email'] }}</span></div>
                        </div>
                    </form>
                @else
                    <div class="alert alert-warning mb-0" role="alert">Email support has not been configured. Ask a platform administrator to set the support mailbox or use WhatsApp below.</div>
                @endif
            </div></div>
            <div class="card"><div class="card-header"><h3 class="card-title">Platform administrators</h3></div>
                <div class="card-body"><p class="text-secondary mb-0">These are the active platform administrator contacts enabled for support. Contact information is read-only and managed centrally.</p></div>
                @forelse($support['admins'] as $admin)
                    <div class="list-group-item px-3 py-3 border-top"><div class="d-flex align-items-center gap-3"><span class="avatar bg-blue-lt text-blue">{{ mb_strtoupper(mb_substr($admin['name'], 0, 2)) }}</span><div class="flex-fill"><div class="fw-semibold">{{ $admin['name'] }}</div><div class="small text-secondary">Platform administrator</div></div><div class="text-end">
                        @if($admin['email'])<a href="mailto:{{ $admin['email'] }}" class="d-block text-break">{{ $admin['email'] }}</a>@endif
                        @if($admin['phone'])<div class="text-secondary small">{{ $admin['phone'] }}</div>@endif
                    </div></div></div>
                @empty
                    <div class="card-body border-top"><p class="text-secondary mb-0">No administrator contact records are currently available. Use the official support channels shown on this page.</p></div>
                @endforelse
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card mb-3"><div class="card-body"><h3 class="card-title">Contact information</h3><dl class="row mb-0"><dt class="col-5 text-secondary">Team</dt><dd class="col-7">{{ $support['name'] }}</dd><dt class="col-5 text-secondary">Email</dt><dd class="col-7 text-break">@if($support['email'])<a href="mailto:{{ $support['email'] }}">{{ $support['email'] }}</a>@else Not configured @endif</dd><dt class="col-5 text-secondary">Hours</dt><dd class="col-7">{{ $support['hours'] }}</dd><dt class="col-5 text-secondary">Response</dt><dd class="col-7">{{ $support['replyTime'] }}</dd></dl></div></div>
            <div class="card mb-3"><div class="card-body"><h3 class="card-title">WhatsApp support</h3><p class="text-secondary">Open WhatsApp with a prefilled request. You can edit the message before sending it.</p>
                @if($whatsappUrl)<a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-success w-100">Message support on WhatsApp</a><div class="text-secondary small mt-2">+{{ $support['whatsapp'] }}</div>
                @else<div class="alert alert-warning mb-0">WhatsApp support number is not configured.</div>@endif
            </div></div>
            <div class="card"><div class="card-body"><h3 class="card-title">Before contacting support</h3><ol class="text-secondary ps-3 mb-3"><li>Check the relevant user guide.</li><li>Record the page URL and the exact error message.</li><li>Include your institution/branch and approximate time.</li><li>Do not send passwords, OTPs or financial secrets.</li></ol><a href="{{ route('help.docs.show', 'troubleshooting') }}" class="btn btn-outline-primary w-100">Troubleshooting guide</a></div></div>
        </div>
    </div>
</div></div>
@endsection
