@php
    $branchOptions = isset($branches) && is_iterable($branches) ? collect($branches) : collect();
    $cashboxOptions = isset($cashboxes) && is_iterable($cashboxes) ? collect($cashboxes) : collect();
    $bankOptions = isset($bankAccounts) && is_iterable($bankAccounts) ? collect($bankAccounts) : collect();
    $filterStatuses = $filterStatuses ?? [];
    $periodLabels = [
        'all'=>'All dates', 'today'=>'Today', 'yesterday'=>'Yesterday',
        'this_week'=>'This week', 'last_week'=>'Last week',
        'this_month'=>'This month', 'last_month'=>'Last month',
        'this_quarter'=>'This quarter', 'last_quarter'=>'Last quarter',
        'this_year'=>'This year', 'last_year'=>'Last year',
        'last_7_days'=>'Last 7 days', 'last_30_days'=>'Last 30 days',
        'custom'=>'Custom date range',
    ];
    $currentPeriod = request('period', 'this_month');
    $filterId = 'banking-filters-' . str_replace('.', '-', Route::currentRouteName() ?? 'list');
@endphp
<div class="card-body border-bottom py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <form action="{{ url()->current() }}" method="GET" class="d-flex gap-2">
                @foreach(request()->except(['q','page']) as $key => $value)
                    @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Search records..." aria-label="Search records">
                <button class="btn btn-outline-primary" type="submit"><i class="ti ti-search me-1"></i> Search</button>
            </form>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#{{ $filterId }}">
                <i class="ti ti-adjustments-horizontal me-1"></i> Advanced filters
            </button>
            <a class="btn btn-outline-secondary" href="{{ url()->current() }}">Clear</a>
        </div>
        <span class="text-secondary small">
            {{ $periodLabels[$currentPeriod] ?? 'All dates' }}
            @if(!empty($dates['from']) || !empty($dates['to']))
                ({{ $dates['from'] ?? 'Beginning' }} – {{ $dates['to'] ?? 'Present' }})
            @endif
        </span>
    </div>
</div>
<div class="modal modal-blur fade" id="{{ $filterId }}" tabindex="-1" aria-labelledby="{{ $filterId }}-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <form method="GET" action="{{ url()->current() }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $filterId }}-title"><i class="ti ti-filter me-2"></i>Filter records</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="{{ $filterId }}-q" class="form-label">Search</label>
                            <input id="{{ $filterId }}-q" class="form-control" name="q" value="{{ request('q') }}" placeholder="e.g. reference, code or bank name">
                            <div class="form-hint">Search available fields in this register.</div>
                        </div>
                        @if(!empty($filterStatuses))
                        <div class="col-md-6">
                            <label for="{{ $filterId }}-status" class="form-label">Status</label>
                            <select id="{{ $filterId }}-status" class="form-select" name="status">
                                <option value="">All statuses</option>
                                @foreach($filterStatuses as $value => $label)
                                    <option value="{{ $value }}" @selected((string)request('status')===(string)$value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        @endif
                        <div class="col-md-6">
                            <label for="{{ $filterId }}-period" class="form-label">Time period</label>
                            <select id="{{ $filterId }}-period" class="form-select" name="period">
                                @foreach($periodLabels as $value => $label)
                                    <option value="{{ $value }}" @selected($currentPeriod===$value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="form-hint">For reconciliations, results overlap the selected dates.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="{{ $filterId }}-perpage" class="form-label">Records per page</label>
                            <select id="{{ $filterId }}-perpage" name="per_page" class="form-select">
                                @foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected((int)request('per_page',25)===$size)>{{ $size }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="{{ $filterId }}-from" class="form-label">Start date</label>
                            <input type="date" id="{{ $filterId }}-from" name="from" value="{{ request('from') }}" class="form-control">
                            <div class="form-hint">Used when time period is Custom date range.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="{{ $filterId }}-to" class="form-label">End date</label>
                            <input type="date" id="{{ $filterId }}-to" name="to" value="{{ request('to') }}" class="form-control">
                        </div>
                        @if($branchOptions->isNotEmpty())
                            <div class="col-md-6">
                                <label for="{{ $filterId }}-branch" class="form-label">Branch</label>
                                <select id="{{ $filterId }}-branch" class="form-select" name="branch_id">
                                    <option value="">All authorized branches</option>
                                    @foreach($branchOptions as $branch)
                                        <option value="{{ data_get($branch,'id') }}" @selected((string)request('branch_id')===(string)data_get($branch,'id'))>{{ data_get($branch,'name') }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        @if($cashboxOptions->isNotEmpty())
                            <div class="col-md-6"><label class="form-label" for="{{ $filterId }}-cashbox">Cashbox</label>
                                <select class="form-select" id="{{ $filterId }}-cashbox" name="cashbox_id"><option value="">All cashboxes</option>
                                    @foreach($cashboxOptions as $box)<option value="{{ $box->id }}" @selected((string)request('cashbox_id')===(string)$box->id)>{{ $box->code }} — {{ $box->name }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                        @if($bankOptions->isNotEmpty())
                            <div class="col-md-6"><label class="form-label" for="{{ $filterId }}-bank">Bank account</label>
                                <select class="form-select" id="{{ $filterId }}-bank" name="bank_account_id"><option value="">All bank accounts</option>
                                    @foreach($bankOptions as $bank)<option value="{{ $bank->id }}" @selected((string)request('bank_account_id')===(string)$bank->id)>{{ $bank->bank_name }} — {{ $bank->account_name }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                        @if(isset($showMovementType) && $showMovementType)
                            <div class="col-md-6"><label class="form-label" for="{{ $filterId }}-movement">Movement type</label>
                                <x-ui.select :id="$filterId.'-movement'" name="movement_type" :options="\App\Support\FormOptions::movementTypes()" :value="request('movement_type')" placeholder="All movement types" /></div>
                        @endif
                    </div>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-outline-secondary me-auto" href="{{ url()->current() }}">Reset filters</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Apply filters</button>
                </div>
            </form>
        </div>
    </div>
</div>
