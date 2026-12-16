@php($editing = isset($record))
@if($errors->any())<div class="alert alert-danger"><strong>Please correct the following:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Application and financial assessment</h3></div><div class="card-body"><div class="row g-3">
  <div class="col-md-12"><label class="form-label required">Loan application</label>
    @if($editing)
      <input class="form-control" value="{{ $record->application?->application_number ?? '#'.$record->application_id }}" readonly><div class="form-hint">The application and appraising officer cannot be changed.</div>
    @else
      <select class="form-select @error('application_id') is-invalid @enderror" name="application_id" required>
        <option value="">Select submitted application</option>
        @foreach($applications as $application)
          <option value="{{ $application->id }}" @selected((string)old('application_id', $selectedApplicationId ?? '') === (string)$application->id)>
            {{ $application->application_number }} — {{ trim(($application->client?->first_name ?? '').' '.($application->client?->last_name ?? '')) ?: ($application->client?->business_name ?? 'Client #'.$application->client_id) }} — {{ \App\Support\Ui\Money::text($application->requested_amount, 2) }}
          </option>
        @endforeach
      </select><div class="form-hint">Only submitted or under-review applications without an existing appraisal or approval decision are listed (up to 500).</div>
    @endif
  </div>
  <div class="col-md-4"><label class="form-label required">Monthly income</label><input placeholder="e.g. 800000" type="number" name="income" min="0" step="0.01" required class="form-control @error('income') is-invalid @enderror" value="{{ old('income', $record->income ?? '') }}"></div>
  <div class="col-md-4"><label class="form-label required">Monthly living / business expenses</label><input placeholder="e.g. 350000" type="number" name="expenses" min="0" step="0.01" required class="form-control @error('expenses') is-invalid @enderror" value="{{ old('expenses', $record->expenses ?? '') }}"></div>
  <div class="col-md-4"><label class="form-label required">Existing monthly debt payments</label><input placeholder="e.g. 100000" type="number" name="existing_debt" min="0" step="0.01" required class="form-control @error('existing_debt') is-invalid @enderror" value="{{ old('existing_debt', $record->existing_debt ?? '') }}"></div>
  <div class="col-md-6"><label class="form-label required">Recommended loan amount</label><input placeholder="e.g. 1200000" type="number" name="recommended_amount" min="0" step="0.01" required class="form-control @error('recommended_amount') is-invalid @enderror" value="{{ old('recommended_amount', $record->recommended_amount ?? '') }}"><div class="form-hint">Cannot exceed the requested amount; enter 0 if no loan is recommended.</div></div>
  <div class="col-md-6"><label class="form-label required">Recommendation</label><select name="recommendation" required class="form-select @error('recommendation') is-invalid @enderror"><option value="">Select recommendation</option>@foreach($recommendations as $value => $label)<option value="{{ $value }}" @selected(old('recommendation', $record->recommendation ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
  <div class="col-12"><label class="form-label">Assessment notes / findings</label><textarea name="notes" rows="5" maxlength="10000" class="form-control @error('notes') is-invalid @enderror" placeholder="Document income verification, affordability, risk factors and rationale...">{{ old('notes', $record->notes ?? '') }}</textarea></div>
</div></div></div>
<div class="alert alert-info"><i class="ti ti-info-circle me-1"></i>Debt service ratio = existing monthly debt payments ÷ monthly income × 100. This excludes the proposed loan installment. Appraisal does not approve or disburse a loan.</div>
<div class="d-flex gap-2"><button class="btn btn-primary" type="submit">{{ $editing ? 'Save Changes' : 'Save Appraisal' }}</button><a href="{{ $editing ? route('loans.appraisals.show', $record->id) : route('loans.appraisals.index') }}" class="btn btn-outline-secondary">Cancel</a></div>
