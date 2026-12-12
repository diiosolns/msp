@extends('layouts.platform')

@section('title', 'Subscription #' . $subscription->id)

@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Platform Administration / Billing</div><h2 class="page-title">Subscription #{{ $subscription->id }}</h2><div class="text-secondary mt-1">{{ $subscription->tenant_name }} · {{ $subscription->plan_name }}</div></div><div class="col-auto ms-auto"><a href="{{ route('platform.subscriptions.edit', $subscription->id) }}" class="btn btn-primary">Edit Subscription</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @include('platform.partials.subscriptions-navigation')
    @include('platform.partials.subscriptions-alerts')
    <div class="row g-3 mb-3">
        <div class="col-lg-7"><div class="card h-100"><div class="card-header"><h3 class="card-title">Subscription Details</h3></div><div class="card-body"><dl class="row mb-0">
            <dt class="col-sm-5">Institution</dt><dd class="col-sm-7">{{ $subscription->tenant_name }} ({{ $subscription->tenant_code }})</dd>
            <dt class="col-sm-5">Plan</dt><dd class="col-sm-7">{{ $subscription->plan_name }} ({{ $subscription->plan_code }})</dd>
            <dt class="col-sm-5">Billing Cycle</dt><dd class="col-sm-7">{{ ucwords(str_replace('_', ' ', $subscription->plan_billing_cycle)) }}</dd>
            <dt class="col-sm-5">Agreed Price</dt><dd class="col-sm-7">{{ $subscription->billing_currency }} {{ \App\Support\Ui\Money::text($subscription->agreed_price, 2) }}</dd>
            <dt class="col-sm-5">Status</dt><dd class="col-sm-7">@include('platform.subscriptions.partials.status', ['status' => $subscription->status])</dd>
            <dt class="col-sm-5">Starts</dt><dd class="col-sm-7">{{ \Illuminate\Support\Carbon::parse($subscription->starts_at)->format('d M Y H:i') }}</dd>
            <dt class="col-sm-5">Expires</dt><dd class="col-sm-7">{{ $subscription->ends_at ? \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('d M Y H:i') : 'Open-ended' }}</dd>
            <dt class="col-sm-5">Trial Ends</dt><dd class="col-sm-7">{{ $subscription->trial_ends_at ? \Illuminate\Support\Carbon::parse($subscription->trial_ends_at)->format('d M Y H:i') : '—' }}</dd>
            <dt class="col-sm-5">Cancelled</dt><dd class="col-sm-7">{{ $subscription->cancelled_at ? \Illuminate\Support\Carbon::parse($subscription->cancelled_at)->format('d M Y H:i') : '—' }}</dd>
        </dl></div></div></div>
        <div class="col-lg-5"><div class="card h-100"><div class="card-header"><h3 class="card-title">Administrative Actions</h3></div><div class="card-body">
            @if(!in_array($subscription->status, ['cancelled', 'suspended']))
                <form method="POST" action="{{ route('platform.subscriptions.renew', $subscription->id) }}" class="mb-4">@csrf
                    <label for="ends_at" class="form-label required">Renew / Extend to</label>
                    <input id="ends_at" type="datetime-local" name="ends_at" class="form-control mb-2" required>
                    <div class="form-hint mb-2">Choose a date later than the existing expiry, or later than today for expired subscriptions.</div>
                    <button class="btn btn-outline-primary" type="submit" onclick="return confirm('Extend this subscription without generating an invoice?')">Renew Subscription</button>
                </form>
                <form method="POST" action="{{ route('platform.subscriptions.cancel', $subscription->id) }}" class="mb-3">@csrf
                    <button class="btn btn-outline-warning" type="submit" onclick="return confirm('Cancel this subscription now? Existing invoices and payments will remain unchanged.')">Cancel Subscription</button>
                </form>
            @else
                <div class="text-secondary mb-3">Renewal is unavailable for cancelled or suspended subscriptions.</div>
            @endif
            @if(in_array($subscription->status, ['pending', 'cancelled', 'expired']))
                <form method="POST" action="{{ route('platform.subscriptions.destroy', $subscription->id) }}">@csrf @method('DELETE')
                    <button class="btn btn-outline-danger" type="submit" onclick="return confirm('Permanently delete this subscription? This is blocked when invoices exist.')">Delete Subscription</button>
                </form>
            @endif
            <div class="text-secondary small mt-3">Administrative actions are logged. Renewals do not automatically issue invoices or collect payments; use Issue Invoice to bill the renewed period.</div>
        </div></div></div>
    </div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Invoices</h3><a class="btn btn-sm btn-outline-primary ms-auto" href="{{ route('platform.invoices.create', ['subscription_id' => $subscription->id]) }}">Issue Invoice</a><span class="text-secondary small ms-auto">Latest 50</span></div><div class="table-responsive"><table class="table table-vcenter table-selectable card-table"><thead><tr><th>Invoice</th><th>Period</th><th>Total</th><th>Paid</th><th>Status</th><th>Issued</th></tr></thead><tbody class="table-tbody">@forelse($invoices as $invoice)
        <tr><td class="fw-semibold"><a href="{{ route('platform.invoices.show', $invoice->id) }}">{{ $invoice->invoice_number }}</a></td><td>{{ $invoice->period_start }} – {{ $invoice->period_end }}</td><td>{{ $invoice->currency_code }} {{ \App\Support\Ui\Money::text($invoice->total, 2) }}</td><td>{{ $invoice->currency_code }} {{ \App\Support\Ui\Money::text($invoice->amount_paid, 2) }}</td><td>@include('platform.subscriptions.partials.status', ['status' => $invoice->status])</td><td>{{ $invoice->issued_at }}</td></tr>
        @empty<tr><td colspan="6" class="text-center text-secondary py-4">No invoices recorded for this subscription.</td></tr>@endforelse</tbody></table></div></div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Payments</h3><span class="text-secondary small ms-auto">Latest 50</span></div><div class="table-responsive"><table class="table table-vcenter table-selectable card-table"><thead><tr><th>Invoice</th><th>Amount</th><th>Method</th><th>Provider Reference</th><th>Status</th><th>Paid At</th></tr></thead><tbody class="table-tbody">@forelse($payments as $payment)
        <tr><td><a href="{{ route('platform.payments.show', $payment->id) }}">{{ $payment->invoice_number }}</a></td><td>{{ $payment->currency_code }} {{ \App\Support\Ui\Money::text($payment->amount, 2) }}</td><td>{{ $payment->payment_method }}</td><td>{{ $payment->provider_reference ?? '—' }}</td><td>@include('platform.subscriptions.partials.status', ['status' => $payment->status])</td><td>{{ $payment->paid_at ?? '—' }}</td></tr>
        @empty<tr><td colspan="6" class="text-center text-secondary py-4">No payments recorded for this subscription.</td></tr>@endforelse</tbody></table></div></div>
    @if($subscription->metadata)<div class="card"><div class="card-header"><h3 class="card-title">Metadata</h3></div><div class="card-body"><pre class="mb-0" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode(json_decode($subscription->metadata), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div></div>@endif
</div></div>
@endsection
