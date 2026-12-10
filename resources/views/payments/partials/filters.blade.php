
{{-- resources/views/payments/partials/filters.blade.php --}}

@php
    /*
    |--------------------------------------------------------------------------
    | Normalize filter options
    |--------------------------------------------------------------------------
    | Some controllers may pass true/false to enable filters.
    | Only actual collections or arrays should be iterated.
    */

    $statusOptions = isset($statuses) && is_iterable($statuses)
        ? $statuses
        : [];

    $branchOptions = isset($branches) && is_iterable($branches)
        ? collect($branches)
        : collect();

    $showProvider = isset($providers)
        && $providers !== false
        && $providers !== null;

    $showDirection = isset($directions)
        && $directions !== false
        && $directions !== null;

    $showMethodType = isset($methodTypes)
        && $methodTypes !== false
        && $methodTypes !== null;

    $perPage = (int) request('per_page', 25);

    if (!in_array($perPage, [10, 25, 50, 100], true)) {
        $perPage = 25;
    }

    $fromDate = request('from', '');
    $toDate = request('to', '');
@endphp

<div class="card-body border-bottom py-3">
    <form
        method="GET"
        action="{{ url()->current() }}"
        class="row g-3 align-items-end"
    >

        {{-- Search --}}
        <div class="col-12 col-md-4 col-lg-3">
            <label class="form-label" for="filter-q">
                Search
            </label>

            <input
                type="search"
                id="filter-q"
                name="q"
                class="form-control"
                value="{{ request('q', '') }}"
                placeholder="Transaction no., reference or provider"
                autocomplete="off"
            >
        </div>

        {{-- Status --}}
        @if(count($statusOptions) > 0)
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label" for="filter-status">
                    Status
                </label>

                <select
                    class="form-select"
                    name="status"
                    id="filter-status"
                >
                    <option value="">All statuses</option>

                    @foreach($statusOptions as $value => $label)
                        <option
                            value="{{ $value }}"
                            @selected(
                                (string) request('status', '') ===
                                (string) $value
                            )
                        >
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        {{-- Provider --}}
        @if($showProvider)
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label" for="filter-provider">
                    Provider
                </label>

                <input
                    type="text"
                    class="form-control"
                    id="filter-provider"
                    name="provider"
                    value="{{ request('provider', '') }}"
                    placeholder="e.g. M-Pesa"
                    autocomplete="off"
                >
            </div>
        @endif

        {{-- Direction --}}
        @if($showDirection)
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label" for="filter-direction">
                    Direction
                </label>

                <select
                    class="form-select"
                    name="direction"
                    id="filter-direction"
                >
                    <option value="">Both directions</option>

                    <option
                        value="inbound"
                        @selected(request('direction') === 'inbound')
                    >
                        Inbound
                    </option>

                    <option
                        value="outbound"
                        @selected(request('direction') === 'outbound')
                    >
                        Outbound
                    </option>
                </select>
            </div>
        @endif

        {{-- Payment Method Type --}}
        @if($showMethodType)
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label" for="filter-type">
                    Method Type
                </label>

                <select
                    class="form-select"
                    name="method_type"
                    id="filter-type"
                >
                    <option value="">All types</option>

                    @foreach([
                        'cash' => 'Cash',
                        'mobile_money' => 'Mobile Money',
                        'bank_transfer' => 'Bank Transfer',
                        'card' => 'Card',
                        'other' => 'Other',
                    ] as $value => $label)
                        <option
                            value="{{ $value }}"
                            @selected(request('method_type') === $value)
                        >
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        {{-- Branch --}}
        @if($branchOptions->isNotEmpty())
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label" for="filter-branch">
                    Branch
                </label>

                <select
                    class="form-select"
                    id="filter-branch"
                    name="branch_id"
                >
                    <option value="">All branches</option>

                    @foreach($branchOptions as $branch)
                        @php
                            $branchId = data_get($branch, 'id');
                            $branchName = data_get(
                                $branch,
                                'name',
                                'Branch #' . $branchId
                            );
                        @endphp

                        <option
                            value="{{ $branchId }}"
                            @selected(
                                (string) request('branch_id', '') ===
                                (string) $branchId
                            )
                        >
                            {{ $branchName }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        {{-- From Date --}}
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label" for="filter-from">
                From Date
            </label>

            <input
                type="date"
                class="form-control"
                id="filter-from"
                name="from"
                value="{{ $fromDate }}"
                max="9999-12-31"
            >
        </div>

        {{-- To Date --}}
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label" for="filter-to">
                To Date
            </label>

            <input
                type="date"
                class="form-control"
                id="filter-to"
                name="to"
                value="{{ $toDate }}"
                max="9999-12-31"
            >
        </div>

        {{-- Entries Per Page --}}
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label" for="filter-page">
                Show Entries
            </label>

            <select
                class="form-select"
                id="filter-page"
                name="per_page"
            >
                @foreach([10, 25, 50, 100] as $size)
                    <option
                        value="{{ $size }}"
                        @selected($perPage === $size)
                    >
                        {{ $size }} entries
                    </option>
                @endforeach
            </select>
        </div>

        {{-- Actions --}}
        <div class="col-12">
            <div class="d-flex flex-wrap gap-2">
                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    <i class="ti ti-filter me-1"></i>
                    Apply Filters
                </button>

                <a
                    href="{{ url()->current() }}"
                    class="btn btn-outline-secondary"
                >
                    <i class="ti ti-refresh me-1"></i>
                    Clear Filters
                </a>
            </div>
        </div>

    </form>
</div>
