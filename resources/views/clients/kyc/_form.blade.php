<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">KYC Review Information</h3></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label required" for="client_id">Client</label>
                <select name="client_id" id="client_id" class="form-select @error('client_id') is-invalid @enderror" required {{ isset($record) ? 'disabled' : '' }}>
                    <option value="">Select client</option>
                    @foreach($clients as $client)
                        @php($name = trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: ($client->business_name ?: 'Unnamed client'))
                        <option value="{{ $client->id }}" @selected((string) old('client_id', $record->client_id ?? $selectedClientId ?? '') === (string) $client->id)>{{ $client->client_number }} — {{ $name }}</option>
                    @endforeach
                </select>
                @if(isset($record))<input type="hidden" name="client_id" value="{{ $record->client_id }}"><div class="form-hint">Client association cannot be changed after creation.</div>@endif
                @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label required" for="review_type">Review Type</label>
                <select name="review_type" id="review_type" class="form-select @error('review_type') is-invalid @enderror" required>
                    <option value="">Select type</option>
                    @foreach($reviewTypes as $type)
                        <option value="{{ $type }}" @selected(old('review_type', $record->review_type ?? 'initial') === $type)>{{ ucwords(str_replace('_', ' ', $type)) }}</option>
                    @endforeach
                </select>
                @error('review_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="risk_score">Risk Score (0–100)</label>
                <input type="number" name="risk_score" id="risk_score" min="0" max="100" step="0.01" value="{{ old('risk_score', $record->risk_score ?? '') }}" class="form-control @error('risk_score') is-invalid @enderror" placeholder="Optional">
                @error('risk_score')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-hint">Enter a score only if your institution has an approved scoring method.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label required" for="decision">Review Decision</label>
                <select name="decision" id="decision" class="form-select @error('decision') is-invalid @enderror" required>
                    <option value="">Select decision</option>
                    @foreach($decisions as $decision)
                        <option value="{{ $decision }}" @selected(old('decision', $record->decision ?? 'needs_review') === $decision)>{{ ucwords(str_replace('_', ' ', $decision)) }}</option>
                    @endforeach
                </select>
                @error('decision')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="next_review_at">Next Review Date</label>
                <input type="date" name="next_review_at" id="next_review_at" class="form-control @error('next_review_at') is-invalid @enderror" value="{{ old('next_review_at', isset($record) && $record->next_review_at ? $record->next_review_at->format('Y-m-d') : '') }}">
                @error('next_review_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label class="form-label" for="findings">Review Findings</label>
                <textarea name="findings" id="findings" rows="5" maxlength="20000" class="form-control @error('findings') is-invalid @enderror" placeholder="Record verification findings, concerns and rationale for the decision">{{ old('findings', $record->findings ?? '') }}</textarea>
                @error('findings')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a href="{{ isset($record) ? route('clients.kyc.show', $record->id) : route('clients.kyc.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ isset($record) ? 'Save Changes' : 'Record KYC Review' }}</button>
    </div>
</div>
