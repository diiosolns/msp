<div class="card mb-3"><div class="card-body">
    <form method="GET" action="{{ route('tenant.dashboard') }}" class="row g-2 align-items-end">
        <div class="col-sm-5 col-lg-3"><label class="form-label" for="period">Reporting period</label><select class="form-select" name="period" id="period">
            @foreach(['7'=>'Last 7 days','30'=>'Last 30 days','90'=>'Last 90 days','365'=>'Last 365 days','custom'=>'Custom dates'] as $value=>$label)
                <option value="{{ $value }}" @selected($filters['period']===(string)$value)>{{ $label }}</option>
            @endforeach
        </select></div>
        @if($context['group'] !== 'client')
            <div class="col-sm-5 col-lg-4"><label class="form-label" for="branch_id">Branch</label><select class="form-select" name="branch_id" id="branch_id">
                <option value="">{{ $context['owner'] ? 'All branches' : 'All assigned branches' }}</option>
                @foreach($context['branches'] as $branch)<option value="{{ $branch->id }}" @selected($filters['branch_id']===(int)$branch->id)>{{ $branch->name ?? 'Branch #'.$branch->id }}</option>@endforeach
            </select></div>
        @endif
        <div class="col-auto"><button type="submit" class="btn btn-primary">Filter</button></div>
        <div class="col-auto"><button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#dashboardAdvancedFilters">Advanced filters</button></div>
        <div class="col-auto"><a class="btn btn-ghost-secondary" href="{{ route('tenant.dashboard') }}">Reset</a></div>
    </form>
    <div class="text-secondary small mt-2">{{ $filters['from'] }} to {{ $filters['to'] }} · {{ $context['scope_label'] }}. Current balances are not date-filtered.</div>
</div></div>
<div class="modal modal-blur fade" id="dashboardAdvancedFilters" tabindex="-1" aria-labelledby="dashboardAdvancedFiltersTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form method="GET" action="{{ route('tenant.dashboard') }}">
        <div class="modal-header"><h3 class="modal-title" id="dashboardAdvancedFiltersTitle">Advanced filters</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><p class="text-secondary">Choose a custom date range (up to 365 days).</p><input type="hidden" name="period" value="custom">
            @if($context['group'] !== 'client' && $filters['branch_id'])<input type="hidden" name="branch_id" value="{{ $filters['branch_id'] }}">@endif
            <div class="row g-3"><div class="col-6"><label class="form-label" for="advanced_from">From</label><input type="date" class="form-control" name="from" id="advanced_from" value="{{ $filters['from'] }}" required></div>
            <div class="col-6"><label class="form-label" for="advanced_to">To</label><input type="date" class="form-control" name="to" id="advanced_to" value="{{ $filters['to'] }}" required></div></div>
        </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Apply date range</button></div>
    </form>
</div></div></div>
