@php
    $editing = isset($record);
    $currentBranch = old('branch_id', $record->branch_id ?? '');
    $currentClient = old('client_id', $record->client_id ?? '');
    $currentGroup = old('group_id', $record->group_id ?? '');
    $currentProduct = old('loan_product_id', $record->loan_product_id ?? '');
    $existingCollaterals = $editing ? $record->loanApplicationCollaterals->keyBy('collateral_id') : collect();
    $existingGuarantors = $editing ? $record->loanApplicationGuarantors->keyBy('guarantor_id') : collect();
    $oldCollaterals = old('collaterals');
    $oldGuarantors = old('guarantors');
@endphp
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Application Details</h3></div><div class="card-body"><div class="row g-3">
    <div class="col-md-4"><label for="branch_id" class="form-label required">Branch</label><select id="branch_id" name="branch_id" class="form-select @error('branch_id') is-invalid @enderror" required><option value="">Select branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string) $currentBranch === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select>@error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-4"><label for="client_id" class="form-label required">Applicant / Client</label><select id="client_id" name="client_id" class="form-select @error('client_id') is-invalid @enderror" required><option value="">Select client</option>@foreach($clients as $client)<option data-branch="{{ $client->branch_id }}" value="{{ $client->id }}" @selected((string) $currentClient === (string) $client->id)>{{ $client->client_number }} — {{ $client->business_name ?: trim($client->first_name . ' ' . $client->middle_name . ' ' . $client->last_name) }}</option>@endforeach</select>@error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-4"><label for="group_id" class="form-label">Client Group (optional)</label><select id="group_id" name="group_id" class="form-select @error('group_id') is-invalid @enderror"><option value="">Individual application</option>@foreach($groups as $group)<option data-branch="{{ $group->branch_id }}" value="{{ $group->id }}" @selected((string) $currentGroup === (string) $group->id)>{{ $group->group_code }} — {{ $group->name }}</option>@endforeach</select><small class="form-hint">The client must be an active group member.</small>@error('group_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-6"><label for="loan_product_id" class="form-label required">Loan Product</label><select id="loan_product_id" name="loan_product_id" class="form-select @error('loan_product_id') is-invalid @enderror" required><option value="">Select product</option>@foreach($products as $product)<option value="{{ $product->id }}" data-currency="{{ $product->currency_code }}" data-min="{{ $product->min_principal }}" data-max="{{ $product->max_principal }}" data-min-term="{{ $product->min_term }}" data-max-term="{{ $product->max_term }}" data-term-unit="{{ $product->term_unit }}" data-rate="{{ $product->annual_interest_rate }}" @selected((string) $currentProduct === (string) $product->id)>{{ $product->code }} — {{ $product->name }}</option>@endforeach</select><small id="product-hint" class="form-hint"></small>@error('loan_product_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="requested_amount" class="form-label required">Requested Amount</label><input placeholder="e.g. 1500000" type="number" min="0.01" step="0.01" id="requested_amount" name="requested_amount" class="form-control @error('requested_amount') is-invalid @enderror" value="{{ old('requested_amount', $record->requested_amount ?? '') }}" required>@error('requested_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="term" class="form-label required">Loan Term</label><div class="input-group"><input placeholder="e.g. 12" type="number" min="1" step="1" id="term" name="term" class="form-control @error('term') is-invalid @enderror" value="{{ old('term', $record->term ?? '') }}" required><span id="term-unit" class="input-group-text">Unit</span></div>@error('term')<div class="text-danger small">{{ $message }}</div>@enderror</div>
    <div class="col-12"><label for="purpose" class="form-label">Purpose of Loan</label><textarea id="purpose" name="purpose" rows="3" maxlength="5000" class="form-control @error('purpose') is-invalid @enderror" placeholder="Describe the intended use of the funds">{{ old('purpose', $record->purpose ?? '') }}</textarea>@error('purpose')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-12"><details><summary class="text-secondary">Advanced metadata (optional JSON)</summary><textarea name="metadata" rows="3" class="form-control mt-2 font-monospace @error('metadata') is-invalid @enderror" placeholder='{"source":"walk-in"}'>{{ old('metadata', $editing && $record->metadata ? json_encode($record->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '') }}</textarea>@error('metadata')<div class="invalid-feedback">{{ $message }}</div>@enderror</details></div>
</div></div></div>
<div class="row row-cards mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">Collateral Pledges</h3></div><div class="card-body"><p class="text-secondary small">Only collateral owned by the selected client is shown. Check the items to pledge.</p><div id="collateral-list">
        @forelse($collaterals as $collateral)
            @php
                $oldRow = is_array($oldCollaterals) ? ($oldCollaterals[$collateral->id] ?? null) : null;
                $isSelected = is_array($oldCollaterals) ? !empty($oldRow['selected']) : $existingCollaterals->has($collateral->id);
                $pledgedValue = is_array($oldCollaterals) ? ($oldRow['pledged_value'] ?? '') : ($existingCollaterals->get($collateral->id)?->pledged_value ?? $collateral->estimated_value);
            @endphp
            <div class="border rounded p-2 mb-2 security-row collateral-row" data-client="{{ $collateral->client_id }}"><label class="form-check mb-2"><input type="checkbox" class="form-check-input security-check" name="collaterals[{{ $collateral->id }}][selected]" value="1" @checked($isSelected)><span class="form-check-label fw-semibold">{{ $collateral->collateral_type }} #{{ $collateral->id }}</span></label><div class="text-secondary small mb-2">{{ Str::limit($collateral->description, 75) }} · {{ $collateral->currency_code }} {{ \App\Support\Ui\Money::text($collateral->estimated_value, 2) }}</div><label class="form-label small">Pledged Value</label><input type="number" step="0.01" min="0.01" class="form-control form-control-sm" name="collaterals[{{ $collateral->id }}][pledged_value]" value="{{ $pledgedValue }}"></div>
        @empty <p class="text-secondary">No collateral records available.</p> @endforelse
    </div></div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">Guarantors</h3></div><div class="card-body"><p class="text-secondary small">Select guarantors and the amount each guarantees. Acceptance is recorded separately.</p><div id="guarantor-list">
        @forelse($guarantors as $guarantor)
            @php
                $oldRow = is_array($oldGuarantors) ? ($oldGuarantors[$guarantor->id] ?? null) : null;
                $isSelected = is_array($oldGuarantors) ? !empty($oldRow['selected']) : $existingGuarantors->has($guarantor->id);
                $guaranteedAmount = is_array($oldGuarantors) ? ($oldRow['guaranteed_amount'] ?? '') : ($existingGuarantors->get($guarantor->id)?->guaranteed_amount ?? '');
            @endphp
            <div class="border rounded p-2 mb-2 security-row guarantor-row" data-client="{{ $guarantor->client_id ?? '' }}"><label class="form-check mb-2"><input type="checkbox" class="form-check-input security-check" name="guarantors[{{ $guarantor->id }}][selected]" value="1" @checked($isSelected)><span class="form-check-label fw-semibold">{{ $guarantor->full_name }}</span></label><div class="text-secondary small mb-2">{{ $guarantor->phone }}</div><label class="form-label small">Guaranteed Amount</label><input type="number" step="0.01" min="0.01" class="form-control form-control-sm" name="guarantors[{{ $guarantor->id }}][guaranteed_amount]" value="{{ $guaranteedAmount }}"></div>
        @empty <p class="text-secondary">No guarantors available.</p> @endforelse
    </div></div></div></div>
</div>
<div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><h3 class="card-title">Supporting Documents</h3><button type="button" id="add-document" class="btn btn-sm btn-outline-primary">+ Add Document</button></div><div class="card-body">
    <p class="text-secondary small">PDF, JPG or PNG; maximum 10 MB per file. Documents are stored privately. Uploaded documents are retained when editing.</p>
    @if($editing && $record->loanApplicationDocuments->isNotEmpty())<div class="table-responsive mb-3"><table class="table table-sm"><thead><tr><th>Existing Document</th><th>Uploaded</th><th>Verification</th></tr></thead><tbody>@foreach($record->loanApplicationDocuments as $document)<tr><td>{{ $document->document_type }} #{{ $document->id }}</td><td>{{ $document->created_at?->format('d M Y') }}</td><td>{{ $document->verified_at ? 'Verified' : 'Pending' }}</td></tr>@endforeach</tbody></table></div>@endif
    <div id="document-rows"></div>
    <template id="document-template"><div class="row g-2 align-items-end border rounded p-2 mb-2 document-row"><div class="col-md-4"><label class="form-label">Document Type</label><select data-field="document_type" class="form-select" required><option value="">Select document type…</option>@foreach(\App\Support\FormOptions::clientDocumentTypes(\App\Services\Clients\KycRequirements::configuredTypes(app(\App\Support\TenantAccess::class)->id())) as $docGroup => $docTypes)<optgroup label="{{ $docGroup }}">@foreach($docTypes as $docValue => $docLabel)<option value="{{ $docValue }}">{{ $docLabel }}</option>@endforeach</optgroup>@endforeach</select></div><div class="col-md-6"><label class="form-label">File</label><input data-field="file" type="file" accept=".pdf,.jpg,.jpeg,.png" class="form-control"></div><div class="col-md-2"><button type="button" class="btn btn-outline-danger w-100 remove-document">Remove</button></div></div></template>
</div></div>
<div class="card"><div class="card-footer d-flex justify-content-between"><a href="{{ $editing ? route('loans.applications.show', $record->id) : route('loans.applications.index') }}" class="btn btn-outline-secondary">Cancel</a><button type="submit" class="btn btn-primary">{{ $editing ? 'Save Changes' : 'Create Draft Application' }}</button></div></div>
<script>
(function () {
    const branch = document.getElementById('branch_id');
    const client = document.getElementById('client_id');
    const group = document.getElementById('group_id');
    const product = document.getElementById('loan_product_id');
    function filterSelect(select, attr, value) {
        for (const option of select.options) {
            if (!option.value) continue;
            const visible = !!value && option.dataset[attr] === String(value);
            option.hidden = !visible;
            option.disabled = !visible;
            if (!visible && option.selected) select.value = '';
        }
    }
    function updateSecurity() {
        document.querySelectorAll('.security-row').forEach(function (row) {
            const visible = !!client.value && (!row.dataset.client || row.dataset.client === client.value);
            row.hidden = !visible;
            row.querySelectorAll('input').forEach(function (input) {
                input.disabled = !visible;
                if (!visible && input.type === 'checkbox') input.checked = false;
            });
        });
    }
    function updateClientOptions() {
        filterSelect(client, 'branch', branch.value);
        filterSelect(group, 'branch', branch.value);
        updateSecurity();
    }
    function updateProduct() {
        const selected = product.selectedOptions[0];
        const hint = document.getElementById('product-hint');
        const unit = document.getElementById('term-unit');
        hint.textContent = selected?.dataset.currency ?
            `${selected.dataset.currency} ${selected.dataset.min}–${selected.dataset.max}; term ${selected.dataset.minTerm}–${selected.dataset.maxTerm} ${selected.dataset.termUnit}; annual rate ${selected.dataset.rate}%` : '';
        unit.textContent = selected?.dataset.termUnit || 'Unit';
    }
    branch.addEventListener('change', updateClientOptions);
    client.addEventListener('change', updateSecurity);
    product.addEventListener('change', updateProduct);
    updateClientOptions(); updateProduct();

    const rows = document.getElementById('document-rows');
    const template = document.getElementById('document-template');
    let nextDocument = 0;
    function addDocument() {
        const row = template.content.firstElementChild.cloneNode(true);
        const index = nextDocument++;
        row.querySelector('[data-field="document_type"]').name = `documents[${index}][document_type]`;
        row.querySelector('[data-field="file"]').name = `documents[${index}][file]`;
        row.querySelector('.remove-document').addEventListener('click', () => row.remove());
        rows.appendChild(row);
    }
    document.getElementById('add-document').addEventListener('click', addDocument);
})();
</script>
