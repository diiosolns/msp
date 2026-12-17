@extends('layouts.tenant')
@section('title',isset($record)?'Edit Journal Draft':'Create Journal Draft')
@section('content')
@php
    $editing=isset($record);
    $defaultLines=[['account_id'=>'','description'=>'','debit'=>'0.0000','credit'=>'0.0000'],['account_id'=>'','description'=>'','debit'=>'0.0000','credit'=>'0.0000']];
    $draftLines=$editing?$lines->map(fn($l)=>(array)$l)->all():$defaultLines;
    $rows=old('lines',$draftLines);
    $selectedBranch=old('branch_id',$record->branch_id??'');
    $allAssignees=collect($assigneesByBranch)->flatten(1)->unique('id')->sortBy('label')->values();
@endphp
@include('partials.assets.tom-select')
<div class="container-xl py-3">
  <div class="d-flex align-items-center justify-content-between mb-3 gap-2"><div><h2 class="page-title">{{ $editing?'Edit journal draft':'Create journal draft' }}</h2><div class="text-secondary">Only drafts and rejected manual journals may be edited. Saving never changes posted balances.</div></div><a href="{{ $editing?route('accounting.journals.show',$record->id):route('accounting.journals.index') }}" class="btn btn-outline-secondary">Back</a></div>
  @if($errors->any())<div class="alert alert-danger"><strong>Check the following:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <form method="POST" action="{{ $editing?route('accounting.journals.update',$record->id):route('accounting.journals.store') }}">@csrf @if($editing)@method('PUT')@endif
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Journal header</h3></div><div class="card-body"><div class="row g-3">
      <div class="col-md-6"><label class="form-label">Branch *</label><select class="form-select" name="branch_id" id="journal-branch" data-journal-select required><option value="">Select branch...</option>@foreach($options['branches'] as $b)<option value="{{ $b['id'] }}" @selected((string)$selectedBranch===(string)$b['id'])>{{ $b['label'] }}</option>@endforeach</select></div>
      <div class="col-md-6"><label class="form-label">Journal number</label><input placeholder="{{ $editing ? 'Leave blank to keep the current number' : (\App\Services\Tenancy\ReferenceNumberGenerator::blankHint('journal_entry') ?? 'Leave blank to number it automatically') }}" class="form-control" name="journal_number" maxlength="255" value="{{ old('journal_number',$record->journal_number??'') }}"><div class="form-hint">Numbered from Institution settings, Number sequences. Type a number only to override it.</div></div>
      <div class="col-md-4"><label class="form-label">Posting date *</label><input type="date" class="form-control" name="posting_date" value="{{ old('posting_date',$record->posting_date??today()->toDateString()) }}" required></div>
      <div class="col-md-4"><label class="form-label">Document date *</label><input type="date" class="form-control" name="document_date" value="{{ old('document_date',$record->document_date??today()->toDateString()) }}" required></div>
      <div class="col-md-2"><label class="form-label">Currency *</label><x-ui.select name="currency_code" :options="\App\Support\FormOptions::currencyOptions(old('currency_code',$record->currency_code??'TZS'), app(\App\Support\TenantAccess::class)->id())" :value="old('currency_code',$record->currency_code??'TZS')" required searchable placeholder="Select currency…" /></div>
      <div class="col-md-2"><label class="form-label">Exchange rate *</label><input placeholder="1 for base currency" class="form-control" type="number" name="exchange_rate" step="0.00000001" min="0.00000001" value="{{ old('exchange_rate',$record->exchange_rate??'1.00000000') }}" required></div>
      <div class="col-12"><label class="form-label">Description *</label><textarea placeholder="e.g. Correct misposted office rent for November" name="description" class="form-control" rows="2" required>{{ old('description',$record->description??'') }}</textarea></div>
      <div class="col-md-6"><label class="form-label">Suggested checker (optional until submission)</label><select class="form-select" name="assigned_to" id="journal-assignee" data-journal-select><option value="">Assign at submission...</option>@foreach($allAssignees as $u)<option value="{{ $u['id'] }}" @selected((string)old('assigned_to',$record->assigned_to??'')===(string)$u['id'])>{{ $u['label'] }}</option>@endforeach</select><div class="form-hint">Active, authorized institution users are listed, including the institution owner. You may select yourself as checker if you are the owner. The system verifies branch access on saving; self-approval/posting requires an audit reason.</div></div>
    </div></div></div>
    <div class="card"><div class="card-header d-flex justify-content-between"><h3 class="card-title">Debit and credit lines</h3><button class="btn btn-outline-primary btn-sm" id="add-journal-line" type="button"><i class="ti ti-plus me-1"></i>Add line</button></div>
      <div class="table-responsive"><table class="table table-vcenter card-table" id="journal-lines"><thead><tr><th style="min-width:250px">GL account *</th><th>Description</th><th style="min-width:150px">Debit *</th><th style="min-width:150px">Credit *</th><th></th></tr></thead><tbody>
      @foreach($rows as $i=>$line)
        <tr><td><select class="form-select" name="lines[{{ $i }}][account_id]" data-journal-select required><option value="">Select account...</option>@foreach($options['gl'] as $a)<option value="{{ $a['id'] }}" @selected((string)($line['account_id']??'')===(string)$a['id'])>{{ $a['label'] }}</option>@endforeach</select></td>
        <td><input placeholder="e.g. Office rent November" class="form-control" name="lines[{{ $i }}][description]" maxlength="255" value="{{ $line['description']??'' }}"></td>
        <td><input placeholder="0.00" type="number" class="form-control journal-debit" name="lines[{{ $i }}][debit]" min="0" step="0.0001" required value="{{ $line['debit']??'0.0000' }}"></td>
        <td><input placeholder="0.00" type="number" class="form-control journal-credit" name="lines[{{ $i }}][credit]" min="0" step="0.0001" required value="{{ $line['credit']??'0.0000' }}"></td>
        <td><button type="button" class="btn btn-outline-danger btn-sm remove-line" aria-label="Remove line"><i class="ti ti-trash"></i></button></td></tr>
      @endforeach
      </tbody><tfoot><tr><th colspan="2" class="text-end">Totals</th><th id="total-debit" class="text-end">0.0000</th><th id="total-credit" class="text-end">0.0000</th><th></th></tr></tfoot></table></div>
      <div class="card-body"><div id="journal-balance-message" class="text-secondary">Each line must have one positive side; debit and credit totals must match.</div></div>
      <div class="card-footer d-flex justify-content-end gap-2"><a class="btn btn-outline-secondary" href="{{ route('accounting.journals.index') }}">Cancel</a><button type="submit" class="btn btn-primary">{{ $editing?'Save changes':'Save draft' }}</button></div>
    </div>
  </form>
</div>

<template id="journal-line-template">
  <tr>
    <td><select class="form-select" name="lines[__INDEX__][account_id]" data-journal-select required><option value="">Select account...</option>@foreach($options['gl'] as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@endforeach</select></td>
    <td><input placeholder="e.g. Office rent November" class="form-control" name="lines[__INDEX__][description]" maxlength="255"></td>
    <td><input placeholder="0.00" type="number" class="form-control journal-debit" name="lines[__INDEX__][debit]" min="0" step="0.0001" required value="0.0000"></td>
    <td><input placeholder="0.00" type="number" class="form-control journal-credit" name="lines[__INDEX__][credit]" min="0" step="0.0001" required value="0.0000"></td>
    <td><button type="button" class="btn btn-outline-danger btn-sm remove-line" aria-label="Remove line"><i class="ti ti-trash"></i></button></td>
  </tr>
</template>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {

// Tabler advanced select uses its bundled Tom Select plugin, not a custom search widget.
function initJournalSelects(root) {
  if (!window.TomSelect) return;
  (root || document).querySelectorAll('select[data-journal-select]').forEach(function(el) {
    if (el.tomselect) return;
    new TomSelect(el, {
      copyClassesToDropdown: false,
      dropdownParent: 'body',
      create: false,
      allowEmptyOption: true,
      render: {
        item: (data, escape) => `<div>${escape(data.text)}</div>`,
        option: (data, escape) => `<div>${escape(data.text)}</div>`
      }
    });
  });
}

  initJournalSelects(document);
  const tbody=document.querySelector('#journal-lines tbody');
  let next=Date.now();
  function parseAmount(v) { const x=String(v||'0').trim(); if(!/^\d+(\.\d{0,4})?$/.test(x))return 0n; const p=x.split('.'); return BigInt(p[0])*10000n+BigInt((p[1]||'').padEnd(4,'0')); }
  function money(v) { const s=v.toString().padStart(5,'0'); return s.slice(0,-4)+'.'+s.slice(-4); }
  function total() {
    let d=0n,c=0n;
    tbody.querySelectorAll('tr').forEach(row=>{d+=parseAmount(row.querySelector('.journal-debit')?.value);c+=parseAmount(row.querySelector('.journal-credit')?.value);});
    document.getElementById('total-debit').textContent=money(d);
    document.getElementById('total-credit').textContent=money(c);
    const msg=document.getElementById('journal-balance-message');
    msg.className=(d===c&&d>0n?'text-success':'text-warning');
    msg.textContent=d===c&&d>0n?'Journal is balanced. Final validation occurs on the server.':'Debits and credits must be equal and greater than zero.';
  }
  document.getElementById('add-journal-line').addEventListener('click',function() {
    if(tbody.rows.length>=100)return;
    const frag=document.getElementById('journal-line-template').content.cloneNode(true);
    frag.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace('__INDEX__',String(next)));
    tbody.appendChild(frag);
    initJournalSelects(tbody.lastElementChild);
    next++; total();
  });
  tbody.addEventListener('click',function(e) {
    const btn=e.target.closest('.remove-line');
    if(btn && tbody.rows.length>2) {
      const row=btn.closest('tr');
      row.querySelectorAll('select').forEach(s=>s.tomselect?.destroy());
      row.remove(); total();
    }
  });
  tbody.addEventListener('input',total); total();
});
</script>
@endpush
@endsection
