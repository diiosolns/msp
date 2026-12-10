<form method="GET" action="{{ route('reports.'.$type.'.index') }}" class="card mb-3">
    <div class="card-body"><div class="row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label" for="branch_id">Reporting scope</label>
            <select id="branch_id" name="branch_id" class="form-select">
                <option value="">{{ $ownerScope ? 'Entire institution (all branches)' : 'All assigned branches' }}</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" @selected((string)($filters['branch_id'] ?? '') === (string)$branch->id)>
                        {{ $branch->name ?? $branch->branch_name ?? ('Branch #'.$branch->id) }}
                    </option>
                @endforeach
            </select></div>
        <div class="col-md-2"><label class="form-label" for="from">From date</label>
            <input type="date" id="from" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}"></div>
        <div class="col-md-2"><label class="form-label" for="to">To date</label>
            <input type="date" id="to" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label" for="search">Search</label>
            <input type="search" id="search" name="search" class="form-control" maxlength="100" placeholder="Number, status, reference..." value="{{ $filters['search'] ?? '' }}"></div>
        <div class="col-md-2"><button type="submit" class="btn btn-primary w-100"><i class="ti ti-filter me-1"></i>Apply</button></div>
    </div></div>
</form>
