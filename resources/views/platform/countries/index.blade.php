@extends('layouts.platform')
@section('title', 'Countries')
@section('content')
    @include('platform.settings.partials.header', ['title' => 'Countries', 'description' => 'Manage country reference data and international dialing prefixes.', 'createRoute' => 'platform.countries.create'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <div class="row row-cards mb-3">
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-secondary">Total Countries</div><div class="h1 mb-0">{{ $stats['total'] }}</div></div></div></div>

        </div>
        <div class="card card-table">
            <div class="card-header"><div class="row g-2 w-100 align-items-center">
                <div class="col"><h3 class="card-title">Countries List</h3></div>
                <div class="col-auto"><form method="GET" action="{{ route('platform.countries.index') }}" class="d-flex flex-wrap gap-2">
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search country or ISO code..." aria-label="Search Countries">

                    <button type="submit" class="btn btn-primary">Filter</button><a href="{{ route('platform.countries.index') }}" class="btn">Reset</a>
                </form></div>
            </div></div>
            <div class="table-responsive"><table class="table table-vcenter table-selectable card-table">
                <thead><tr><th>ISO 2</th><th>ISO 3</th><th>Name</th><th>Dial Code</th><th class="w-1">Actions</th></tr></thead>
                <tbody class="table-tbody">
                    @forelse($records as $record)
                        <tr><td><strong>{{ $record->iso2 }}</strong></td><td>{{ $record->iso3 }}</td><td>{{ $record->name }}</td><td>{{ $record->dial_code ?: '—' }}</td><td><a href="{{ route('platform.countries.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a></td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-5">No records found. Try adjusting the filters or add a new record.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="card-footer">{{ $records->links() }}</div>
        </div>
    </div></div>
@endsection
