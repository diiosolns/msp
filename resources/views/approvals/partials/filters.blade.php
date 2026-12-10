<form action="{{ $filterRoute }}" method="GET" class="card mb-3">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3"><label class="form-label">Application number</label><input type="search" class="form-control" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Search application"></div>
            <div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">All permitted branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)($filters['branch_id'] ?? '') === (string)$branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}"></div>
            <div class="col-md-2"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}"></div>
            <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach($statusOptions as $option)<option value="{{ $option }}" @selected(($filters['status'] ?? '') === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>@endforeach</select></div>
            @if($filterRoute === route('approvals.history'))<div class="col-md-3"><label class="form-label">Decision owner</label><select name="mine" class="form-select"><option value="0">All authorized history</option><option value="1" @selected(($filters['mine'] ?? '') === '1')>My decisions only</option></select></div>@endif
            <div class="col-auto"><button class="btn btn-primary" type="submit">Apply filters</button></div>
            <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ $filterRoute }}">Reset</a></div>
        </div>
    </div>
</form>
