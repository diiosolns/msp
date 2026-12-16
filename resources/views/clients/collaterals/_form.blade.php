@php
    $editing = isset($record);
    $clientSelection = old('client_id', $record->client_id ?? request('client_id'));
@endphp
<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Collateral Information</h3></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label for="client_id" class="form-label required">Client</label>
                <select name="client_id" id="client_id" class="form-select @error('client_id') is-invalid @enderror" required>
                    <option value="">Select client</option>
                    @foreach ($clients as $client)
                        @php($clientName = trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: ($client->business_name ?: 'Unnamed client'))
                        <option value="{{ $client->id }}" @selected((string) $clientSelection === (string) $client->id)>
                            {{ $client->client_number }} — {{ $clientName }}
                        </option>
                    @endforeach
                </select>
                @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <small class="form-hint">Only clients you can access are shown (up to 1,000).</small>
            </div>
            <div class="col-md-6">
                <label for="collateral_type" class="form-label required">Collateral Type</label>
                <input type="text" name="collateral_type" id="collateral_type" list="collateral-types" maxlength="255" required
                       value="{{ old('collateral_type', $record->collateral_type ?? '') }}"
                       placeholder="e.g. Land, Vehicle, Equipment"
                       class="form-control @error('collateral_type') is-invalid @enderror">
                <datalist id="collateral-types">
                    <option value="Land"></option><option value="Building"></option><option value="Vehicle"></option>
                    <option value="Machinery"></option><option value="Equipment"></option><option value="Inventory"></option>
                    <option value="Fixed Deposit"></option><option value="Other"></option>
                </datalist>
                @error('collateral_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label for="description" class="form-label required">Description</label>
                <textarea name="description" id="description" rows="4" maxlength="10000" required
                          placeholder="Describe the asset, identifying features, location, ownership, etc."
                          class="form-control @error('description') is-invalid @enderror">{{ old('description', $record->description ?? '') }}</textarea>
                @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="estimated_value" class="form-label required">Estimated Value</label>
                <input type="number" name="estimated_value" id="estimated_value" min="0" step="0.0001" required
                       value="{{ old('estimated_value', $record->estimated_value ?? '') }}"
                       class="form-control @error('estimated_value') is-invalid @enderror" placeholder="0.00">
                @error('estimated_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="currency_code" class="form-label required">Currency Code (ISO 4217)</label>
                <x-ui.select name="currency_code" id="currency_code" :options="\App\Support\FormOptions::currencyOptions(old('currency_code', $record->currency_code ?? 'TZS'), app(\App\Support\TenantAccess::class)->id())" :value="old('currency_code', $record->currency_code ?? 'TZS')" required searchable placeholder="Select currency…" />
                @error('currency_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="valuation_date" class="form-label">Valuation Date</label>
                <input type="date" name="valuation_date" id="valuation_date" max="{{ now()->toDateString() }}"
                       value="{{ old('valuation_date', isset($record) ? $record->valuation_date?->format('Y-m-d') : '') }}"
                       class="form-control @error('valuation_date') is-invalid @enderror">
                @error('valuation_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="status" class="form-label required">Status</label>
                <select name="status" id="status" required class="form-select @error('status') is-invalid @enderror">
                    @foreach (['active' => 'Active', 'inactive' => 'Inactive', 'released' => 'Released'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $record->status ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
</div>
<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Ownership Document</h3></div>
    <div class="card-body">
        <label for="ownership_document" class="form-label">Upload Document (optional)</label>
        <input type="file" name="ownership_document" id="ownership_document" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
               class="form-control @error('ownership_document') is-invalid @enderror">
        @error('ownership_document')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <small class="form-hint">PDF, JPG or PNG. Maximum 10 MB. Stored privately; downloads require authorization.</small>
        @if($editing && $record->ownership_document_path)
            <div class="mt-3 d-flex align-items-center gap-3 flex-wrap">
                <a class="btn btn-outline-primary btn-sm" href="{{ route('clients.collaterals.show', ['collateral' => $record->id, 'download' => 'ownership']) }}">
                    Download existing document
                </a>
                <label class="form-check mb-0">
                    <input type="checkbox" name="remove_ownership_document" value="1" class="form-check-input" @checked(old('remove_ownership_document'))>
                    <span class="form-check-label">Remove existing document</span>
                </label>
            </div>
            <small class="form-hint">Uploading a replacement takes precedence over removal.</small>
        @endif
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a href="{{ $editing ? route('clients.collaterals.show', $record->id) : route('clients.collaterals.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save Changes' : 'Register Collateral' }}</button>
    </div>
</div>
