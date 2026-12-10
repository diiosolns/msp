<div class="mb-3">
    <div class="btn-list">
        <a href="{{ route('platform.billing.index') }}" class="btn {{ request()->routeIs('platform.billing.*') ? 'btn-primary' : 'btn-outline-secondary' }}">Billing Overview</a>
        <a href="{{ route('platform.invoices.index') }}" class="btn {{ request()->routeIs('platform.invoices.index') ? 'btn-primary' : 'btn-outline-secondary' }}">Invoices</a>
        <a href="{{ route('platform.invoices.create') }}" class="btn {{ request()->routeIs('platform.invoices.create') ? 'btn-primary' : 'btn-outline-secondary' }}">Issue Invoice</a>
        <a href="{{ route('platform.invoices.overdue') }}" class="btn {{ request()->routeIs('platform.invoices.overdue') ? 'btn-primary' : 'btn-outline-secondary' }}">Overdue</a>
        <a href="{{ route('platform.payments.index') }}" class="btn {{ request()->routeIs('platform.payments.*') ? 'btn-primary' : 'btn-outline-secondary' }}">Payments</a>
    </div>
</div>
