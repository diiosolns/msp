
@extends('layouts.tenant')
@section('title', 'Journal Entries')
@section('content')
@php
    $writer = ($isOwner ?? false) || app(\App\Support\TenantAccess::class)->canManage('accounting.journals.create');
    $statuses = [
        'draft' => 'Draft', 'pending_approval' => 'Pending approval',
        'approved' => 'Approved', 'posted' => 'Posted', 'rejected' => 'Rejected'
    ];
    $periods = [
        'all' => 'All dates', 'today' => 'Today', 'yesterday' => 'Yesterday',
        'this_week' => 'This week', 'last_week' => 'Last week',
        'this_month' => 'This month', 'last_month' => 'Last month',
        'this_quarter' => 'This quarter', 'last_quarter' => 'Last quarter',
        'this_year' => 'This year', 'last_year' => 'Last year',
        'last_7_days' => 'Last 7 days', 'last_30_days' => 'Last 30 days',
        'custom' => 'Custom range'
    ];
@endphp

@once
    <link href="{{ asset('assets/libs/tom-select/dist/css/tom-select.bootstrap5.min.css') }}" rel="stylesheet">
    <script src="{{ asset('assets/libs/tom-select/dist/js/tom-select.base.min.js') }}" defer></script>
@endonce

<div class="container-xl py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="page-title">Journal Entries</h2>
            <div class="text-secondary">Create, review, approve and post general-ledger journals.</div>
        </div>
        <div class="btn-list">
            @if($canManage && $writer)
                <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#journalSettingsModal">
                    <i class="ti ti-settings me-1"></i>Workflow settings
                </button>
            @endif
            @if($writer)
                <a class="btn btn-primary" href="{{ route('accounting.journals.create') }}">
                    <i class="ti ti-plus me-1"></i>New draft
                </a>
            @endif
        </div>
    </div>

    @include('accounting.partials.banking-alerts')
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-body border-bottom">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <form method="GET" action="{{ route('accounting.journals.index') }}" class="d-flex" >
                    <div class="input-group">
                        <input type="search" name="q" class="form-control" placeholder="Search journal no. or description" value="{{ request('q') }}">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="ti ti-search me-1"></i>Search
                        </button>
                    </div>
                    @foreach(request()->except(['q', 'page']) as $key => $value)
                        @if(is_scalar($value))
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                </form>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#journalFiltersModal">
                    <i class="ti ti-adjustments-horizontal me-1"></i>Advanced filters
                </button>
                <a href="{{ route('accounting.journals.index') }}" class="btn btn-outline-secondary">Clear</a>
                <span class="text-secondary small ms-auto">{{ $records->total() }} journals</span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter table-hover card-table">
                <thead>
                    <tr>
                        <th>Journal</th>
                        <th>Posting date</th>
                        <th>Description</th>
                        <th>Currency</th>
                        <th class="text-end">Debit</th>
                        <th class="text-end">Credit</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $j)
                        <tr>
                            <td class="fw-semibold">{{ $j->journal_number }}</td>
                            <td>{{ $j->posting_date }}</td>
                            <td class="text-secondary" style="max-width:240px">
                                <span class="text-truncate d-block">{{ $j->description }}</span>
                            </td>
                            <td>{{ $j->currency_code }}</td>
                            <td class="text-end font-monospace">{{ $j->total_debit }}</td>
                            <td class="text-end font-monospace">{{ $j->total_credit }}</td>
                            <td>
                                <span class="badge bg-{{ $j->status === 'posted' ? 'green' : ($j->status === 'rejected' ? 'red' : 'azure') }}-lt">
                                    {{ $statuses[$j->status] ?? ucfirst($j->status) }}
                                </span>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('accounting.journals.show', $j->id) }}">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-secondary py-5">No journals match these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $records->links() }}</div>
    </div>
</div>

{{-- Advanced Filters Modal --}}
<div class="modal modal-blur fade" id="journalFiltersModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="GET" action="{{ route('accounting.journals.index') }}">
                <div class="modal-header">
                    <h5 class="modal-title">Advanced journal filters</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Search</label>
                            <input class="form-control" name="q" value="{{ request('q') }}" placeholder="Journal number or description">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select class="form-select" data-journal-select name="status">
                                <option value="">All statuses</option>
                                @foreach($statuses as $value => $label)
                                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Branch</label>
                            <select class="form-select" data-journal-select name="branch_id">
                                <option value="">All authorized branches</option>
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}" @selected((string) request('branch_id') === (string) $b->id)>{{ $b->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Assigned checker</label>
                            <select class="form-select" data-journal-select name="assigned_to">
                                <option value="">All users</option>
                                @foreach($users as $u)
                                    <option value="{{ $u->id }}" @selected((string) request('assigned_to') === (string) $u->id)>{{ $u->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Source</label>
                            <select class="form-select" data-journal-select name="source_module">
                                <option value="">All sources</option>
                                <option value="manual" @selected(request('source_module') === 'manual')>Manual</option>
                                <option value="accounting" @selected(request('source_module') === 'accounting')>Accounting reversal</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Date range</label>
                            <select class="form-select" data-journal-select name="period">
                                @foreach($periods as $value => $label)
                                    <option value="{{ $value }}" @selected(request('period', 'this_month') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">From</label>
                            <input type="date" class="form-control" name="from" value="{{ request('from') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">To</label>
                            <input type="date" class="form-control" name="to" value="{{ request('to') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Per page</label>
                            <select class="form-select" name="per_page">
                                @foreach([10, 25, 50, 100] as $n)
                                    <option value="{{ $n }}" @selected((int) request('per_page', 25) === $n)>{{ $n }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-outline-secondary me-auto" href="{{ route('accounting.journals.index') }}">Reset</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Apply filters</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Journal Workflow Settings Modal --}}
@if($canManage && $writer)
    <div class="modal modal-blur fade" id="journalSettingsModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('accounting.journals.workflow-settings') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Journal approval settings</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label">Approval mode</label>
                        <select class="form-select" name="approval_mode" id="journal-approval-mode">
                            <option value="standard" @selected($settings->approval_mode === 'standard')>Standard — assigned checker approves &amp; posts</option>
                            <option value="advanced" @selected($settings->approval_mode === 'advanced')>Advanced — approve, then post</option>
                        </select>
                        <label class="form-label mt-3">Separate posting user</label>
                        <select class="form-select" name="separate_poster">
                            <option value="0" @selected(!$settings->separate_poster)>No — approver may also post</option>
                            <option value="1" @selected($settings->separate_poster)>Yes — different maker, approver &amp; poster</option>
                        </select>
                        <div class="form-hint mt-2">
                            Changes apply to newly submitted journals only. Use Advanced mode for separate posting users.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary">Save settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Initialize Tabler's bundled Tom Select plugin.
    function initJournalSelects(root) {
        if (!window.TomSelect) return;

        (root || document).querySelectorAll('select[data-journal-select]').forEach(function (el) {
            if (el.tomselect) return;

            new TomSelect(el, {
                copyClassesToDropdown: false,
                dropdownParent: 'body',
                create: false,
                allowEmptyOption: true,
                render: {
                    item: (data, escape) => `<div>${escape(data.text)}</div>`,
                    option: (data, escape) => `<div>${escape(data.text)}</div>`
                }
            });
        });
    }

    initJournalSelects(document);
});
</script>
@endsection
