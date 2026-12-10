@extends('layouts.platform')

@section('title', 'Subscription Expiry & Renewals')

@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="page-pretitle">Platform Administration / Billing</div><h2 class="page-title">Expiry &amp; Renewal Report</h2><p class="text-secondary mt-1">Review subscriptions approaching expiry or already past their end date.</p></div></div>
<div class="page-body"><div class="container-xl">
    @include('platform.partials.subscriptions-navigation')
    @include('platform.partials.subscriptions-alerts')
    <div class="card"><div class="card-table">
        <div class="card-header"><div class="row w-100 g-2 align-items-center"><div class="col-md-12"><h3 class="card-title mb-0">{{ $scope === 'overdue' ? 'Past Expiry' : 'Upcoming Expiries' }}</h3><p class="text-secondary m-0">Only active, trialing and past-due subscriptions with an end date are included.</p></div><div class="col-md-auto">
            <form method="GET" action="{{ route('platform.subscriptions.expiring') }}" class="d-flex gap-2 flex-wrap">
                <select name="scope" class="form-select w-auto" aria-label="Report type"><option value="upcoming" @selected($scope === 'upcoming')>Upcoming</option><option value="overdue" @selected($scope === 'overdue')>Past expiry</option></select>
                <select name="days" class="form-select w-auto" aria-label="Upcoming window"><option value="7" @selected($days === 7)>7 days</option><option value="30" @selected($days === 30)>30 days</option><option value="60" @selected($days === 60)>60 days</option><option value="90" @selected($days === 90)>90 days</option></select>
                <button class="btn btn-primary" type="submit">Apply</button>
            </form>
        </div></div></div>
        <div class="table-responsive"><table class="table table-vcenter table-selectable card-table"><thead><tr><th>Institution</th><th>Plan</th><th>Status</th><th>Expiry</th><th>Days</th><th>Actions</th></tr></thead><tbody class="table-tbody">
            @forelse($subscriptions as $subscription)
                @php $remaining = (int) floor((\Illuminate\Support\Carbon::parse($subscription->ends_at)->getTimestamp() - now()->getTimestamp()) / 86400); @endphp
                <tr><td class="fw-semibold">{{ $subscription->tenant_name }}</td><td>{{ $subscription->plan_name }}</td><td>@include('platform.subscriptions.partials.status', ['status' => $subscription->status])</td><td>{{ \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('d M Y H:i') }}</td><td><span class="badge {{ $remaining < 0 ? 'bg-danger-lt' : ($remaining <= 7 ? 'bg-warning-lt' : 'bg-secondary-lt') }}">{{ $remaining < 0 ? abs($remaining) . ' days overdue' : $remaining . ' days left' }}</span></td><td><a href="{{ route('platform.subscriptions.show', $subscription->id) }}" class="btn btn-sm btn-outline-primary">Review / Renew</a></td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-5">No matching subscriptions for the selected reporting window.</td></tr>@endforelse
        </tbody></table></div>
        <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2"><span class="text-secondary">{{ $subscriptions->total() }} matching subscription(s)</span>{{ $subscriptions->links() }}</div>
    </div></div>
    <div class="text-secondary small mt-3">This is a read-only report. Expired dates do not automatically change subscription status. Implement scheduled expiry transitions separately if required.</div>
</div></div>
@endsection
