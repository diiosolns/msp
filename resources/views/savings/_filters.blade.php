<form method="GET" action="{{ url()->current() }}" class="card-header">
    <div class="row g-2 w-100 align-items-end">
        <div class="col-12 col-md-3"><label class="form-label">Search</label><input name="search" class="form-control" value="{{ request('search') }}" placeholder="{{ $searchPlaceholder ?? 'Search records' }}"></div>
        @if($withStatus ?? true)
        <div class="col-6 col-md-2"><label class="form-label">Status</label>@if(!empty($statusOptions))<x-ui.select name="status" id="filter-status" :options="$statusOptions" :value="request('status')" placeholder="Any status" />@else<input name="status" class="form-control" value="{{ request('status') }}" placeholder="Any status">@endif</div>
        @endif
        @if($withDates ?? false)
        <div class="col-6 col-md-2"><label class="form-label">From</label><input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}"></div>
        <div class="col-6 col-md-2"><label class="form-label">To</label><input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}"></div>
        @endif
        <div class="col-auto"><label class="form-label">Rows</label><select name="per_page" class="form-select">@foreach([10,20,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',20)===$n)>{{ $n }}</option>@endforeach</select></div>
        <div class="col-auto"><button class="btn btn-primary" type="submit">Filter</button></div>
        <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ url()->current() }}">Reset</a></div>
    </div>
</form>
