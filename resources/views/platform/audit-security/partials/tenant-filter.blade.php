<select name="tenant_id" class="form-select" aria-label="Filter by institution">
    <option value="">All institutions</option>
    @foreach($tenants as $tenant)
        <option value="{{ $tenant->id }}" @selected((string) request('tenant_id') === (string) $tenant->id)>{{ $tenant->legal_name }}</option>
    @endforeach
</select>
