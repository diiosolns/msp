@php
    $editing = isset($record);
    $clientSelection = old('client_id', $record->client_id ?? request('client_id'));
@endphp
<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Document Information</h3></div>
    <div class="card-body"><div class="row g-3">
        <div class="col-md-6">
            <label class="form-label required" for="client_id">Client</label>
            <select name="client_id" id="client_id" required class="form-select js-document-select @error('client_id') is-invalid @enderror">
                <option value="">Select client</option>
                @foreach($clients as $client)
                    @php($clientName = trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: ($client->business_name ?: 'Unnamed client'))
                    <option value="{{ $client->id }}" @selected((string) $clientSelection === (string) $client->id)>{{ $client->client_number }} — {{ $clientName }}</option>
                @endforeach
            </select>
            @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <small class="form-hint">Shows up to 1,000 clients from accessible branches.</small>
        </div>
        <div class="col-md-6">
            <label class="form-label required" for="document_type">Document Type</label>
            <input name="document_type" id="document_type" list="document-types" maxlength="255" required value="{{ old('document_type', $record->document_type ?? '') }}" class="form-control @error('document_type') is-invalid @enderror" placeholder="e.g. National ID, Passport">
            @php($configuredTypes = \App\Services\Clients\KycRequirements::configuredTypes(app(\App\Support\TenantAccess::class)->id()))
            <datalist id="document-types">
                @foreach($configuredTypes as $configured)<option value="{{ $configured }}">Configured KYC type</option>@endforeach
                <option value="National ID"></option><option value="Passport"></option><option value="Driving Licence"></option>
                <option value="Voter ID"></option><option value="Birth Certificate"></option><option value="Business Registration"></option>
                <option value="TIN Certificate"></option><option value="Proof of Address"></option><option value="Other"></option>
            </datalist>
            @error('document_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
            @if(count($configuredTypes))<div class="form-hint">KYC requirements match these names (case and punctuation ignored): {{ implode(', ', $configuredTypes) }}.</div>@endif
        </div>
        <div class="col-md-6">
            <label class="form-label" for="document_number">Document Number</label>
            <input type="text" name="document_number" id="document_number" maxlength="255" autocomplete="off" value="" class="form-control @error('document_number') is-invalid @enderror" placeholder="{{ $editing && $record->document_number_encrypted ? 'Encrypted number on file; enter only to replace' : 'Optional document number' }}">
            @error('document_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <small class="form-hint">Stored encrypted. {{ $editing ? 'Leave blank to keep the current number.' : 'Not displayed after saving.' }}</small>
        </div>
        <div class="col-md-6">
            <label class="form-label required" for="status">Verification Status</label>
            @if($editing)
                <select class="form-select @error('status') is-invalid @enderror" name="status" id="status" required>
                    @foreach(['pending'=>'Pending', 'verified'=>'Verified', 'rejected'=>'Rejected', 'expired'=>'Expired'] as $value=>$label)
                        <option value="{{ $value }}" @selected(old('status', $record->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <small class="form-hint">Replacing a file or changing the client, type or number resets status to Pending.</small>
            @else
                <input type="hidden" name="status" value="pending">
                <input class="form-control" value="Pending (awaiting verification)" disabled>
            @endif
            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="form-label" for="issued_at">Issue Date</label>
            <input type="date" name="issued_at" id="issued_at" max="{{ now()->toDateString() }}" value="{{ old('issued_at', $editing ? $record->issued_at?->format('Y-m-d') : '') }}" class="form-control @error('issued_at') is-invalid @enderror">
            @error('issued_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="form-label" for="expires_at">Expiry Date</label>
            <input type="date" name="expires_at" id="expires_at" value="{{ old('expires_at', $editing ? $record->expires_at?->format('Y-m-d') : '') }}" class="form-control @error('expires_at') is-invalid @enderror">
            @error('expires_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div></div>
</div>
<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Secure Document File</h3></div>
    <div class="card-body">
        <label class="form-label {{ $editing ? '' : 'required' }}" for="document_file">{{ $editing ? 'Replace Document File (optional)' : 'Upload Document File' }}</label>
        <input type="file" name="document_file" id="document_file" {{ $editing ? '' : 'required' }} accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="form-control @error('document_file') is-invalid @enderror">
        @error('document_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <small class="form-hint">PDF, JPG or PNG, maximum 10 MB. Stored privately and accessible only to authorized users.</small>
        @if($editing)
            <div class="mt-3 d-flex align-items-center gap-2 flex-wrap">
                <span class="text-secondary small">{{ $record->storage_path ? 'File on record' : 'No file recorded' }}</span>
                @if($record->storage_path)
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('clients.documents.show', ['document' => $record->id, 'download' => '1']) }}">Download Current File</a>
                @endif
            </div>
        @endif
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a class="btn btn-outline-secondary" href="{{ $editing ? route('clients.documents.show', $record->id) : route('clients.documents.index') }}">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save Changes' : 'Upload Document' }}</button>
    </div>
</div>
