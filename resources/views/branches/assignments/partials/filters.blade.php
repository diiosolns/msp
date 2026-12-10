<div class="modal modal-blur fade" id="assignmentFiltersModal" tabindex="-1" aria-labelledby="assignmentFiltersTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <form method="GET" action="{{ route('branches.assignments.index') }}" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="assignmentFiltersTitle">Advanced assignment filters</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="filter-branch">Branch</label>
                        <select class="form-select" id="filter-branch" name="branch_id">
                            <option value="">All branches</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string)($filters['branch_id'] ?? '') === (string)$branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="filter-user">User</label>
                        <select class="form-select" id="filter-user" name="user_id">
                            <option value="">All users</option>
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" @selected((string)($filters['user_id'] ?? '') === (string)$user->id)>{{ $user->name }} ({{ $user->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="filter-state">Assignment status</label>
                        <select class="form-select" id="filter-state" name="state">
                            @foreach(['all'=>'All assignments','active'=>'Active','ended'=>'Ended','primary'=>'Active primary only'] as $value=>$label)
                                <option value="{{ $value }}" @selected(($filters['state'] ?? 'all') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="filter-period">Assigned date</label>
                        <select class="form-select" id="filter-period" name="period">
                            @foreach(['all'=>'All dates','today'=>'Today','yesterday'=>'Yesterday','this_week'=>'This week','last_week'=>'Last week','this_month'=>'This month','last_month'=>'Last month','last_7_days'=>'Last 7 days','last_30_days'=>'Last 30 days','custom'=>'Custom date range'] as $value=>$label)
                                <option value="{{ $value }}" @selected(($filters['period'] ?? 'all') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="filter-from">Assigned from</label>
                        <input class="form-control" type="date" id="filter-from" name="from" value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="filter-to">Assigned to</label>
                        <input class="form-control" type="date" id="filter-to" name="to" value="{{ $filters['to'] ?? '' }}">
                    </div>
                </div>
                <div class="form-hint mt-2">Select <strong>Custom date range</strong> to use the start/end dates. Other periods are calculated automatically.</div>
            </div>
            <div class="modal-footer">
                <a href="{{ route('branches.assignments.index') }}" class="btn btn-outline-secondary">Clear all</a>
                <button type="button" class="btn me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Apply filters</button>
            </div>
            <input type="hidden" name="q" value="{{ $filters['q'] ?? '' }}">
            <input type="hidden" name="per_page" value="{{ $filters['per_page'] ?? 25 }}">
        </form>
    </div>
</div>
