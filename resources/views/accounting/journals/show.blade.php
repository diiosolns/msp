@extends('layouts.tenant')
@section('title','Journal '.$record->journal_number)
@section('content')
@php
  $uid=(int)auth()->id();
  $writer=($isOwner ?? false) || app(\App\Support\TenantAccess::class)->canManage('accounting.journals.create');
  $ownerOverride=$isOwner && $writer;
  $maker=(int)$record->created_by===$uid;
  $isChecker=$writer && ($ownerOverride || ((int)$record->assigned_to===$uid && !$maker));
  $isPoster=$writer && ($ownerOverride || ((int)$record->posting_assignee_id===$uid && !$maker));
  $isRejecter=$writer && (int)$record->assigned_to===$uid && ($ownerOverride || !$maker);
  $editable=$writer && $record->source_module==='manual' && in_array($record->status,['draft','rejected'],true) && ($maker||$canManage);
  $submittable=$writer && in_array($record->status,['draft','rejected'],true) && ($maker||$canManage);
  $reassignable=$writer && $canManage && (in_array($record->status,['draft','rejected','pending_approval'],true) || ($record->status==='approved' && $record->requires_separate_poster));
  $reversible=$writer && $record->status==='posted' && !$record->reversed_by_id;
@endphp
@include('partials.assets.tom-select')
<div class="container-xl py-3">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><div><h2 class="page-title">{{ $record->journal_number }} <span class="badge bg-{{ $record->status==='posted'?'green':($record->status==='rejected'?'red':'azure') }}-lt ms-2">{{ ucfirst(str_replace('_',' ',$record->status)) }}</span></h2><div class="text-secondary">{{ $record->description }}</div></div><div class="btn-list"><a href="{{ route('accounting.journals.index') }}" class="btn btn-outline-secondary">Back to journals</a>@if($editable)<a href="{{ route('accounting.journals.edit',$record->id) }}" class="btn btn-outline-primary"><i class="ti ti-pencil me-1"></i>Edit draft</a>@endif</div></div>
  @include('accounting.partials.banking-alerts')
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Journal details</h3></div><div class="card-body"><div class="row g-3">
    <div class="col-md-3"><div class="text-secondary">Posting date</div><strong>{{ $record->posting_date }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Document date</div><strong>{{ $record->document_date }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Currency</div><strong>{{ $record->currency_code }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Exchange rate</div><strong>{{ $record->exchange_rate }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Total debit</div><strong class="font-monospace">{{ $record->total_debit }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Total credit</div><strong class="font-monospace">{{ $record->total_credit }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Workflow</div><strong>{{ ucfirst($record->workflow_mode??'standard') }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Posted at</div><strong>{{ $record->posted_at??'Not posted' }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Maker</div><strong>{{ $record->created_by ? ($userNames[$record->created_by]??('User #'.$record->created_by)) : 'Legacy draft — requires review' }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Assigned checker</div><strong>{{ $record->assigned_to ? ($userNames[$record->assigned_to]??('User #'.$record->assigned_to)) : 'Not assigned' }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Posting user</div><strong>{{ $record->posting_assignee_id ? ($userNames[$record->posting_assignee_id]??('User #'.$record->posting_assignee_id)) : 'Not assigned' }}</strong></div>
    <div class="col-md-3"><div class="text-secondary">Approver</div><strong>{{ $record->approved_by ? ($userNames[$record->approved_by]??('User #'.$record->approved_by)) : 'Not approved' }}</strong></div>
    @if($record->rejection_reason)<div class="col-12"><div class="alert alert-warning mb-0">Rejected: {{ $record->rejection_reason }}</div></div>@endif
  </div></div></div>
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Journal lines</h3></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>GL account</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Base debit</th><th class="text-end">Base credit</th></tr></thead><tbody>@foreach($lines as $line)<tr><td>{{ $line->account_code }} — {{ $line->account_name }}</td><td>{{ $line->description??'—' }}</td><td class="text-end font-monospace">{{ $line->debit }}</td><td class="text-end font-monospace">{{ $line->credit }}</td><td class="text-end font-monospace">{{ $line->base_debit }}</td><td class="text-end font-monospace">{{ $line->base_credit }}</td></tr>@endforeach</tbody></table></div></div>
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Workflow actions</h3></div><div class="card-body"><div class="btn-list">
    @if($canManage && $writer && $record->status==='draft' && !$record->created_by)<button type="button" class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#journalAdoptModal">Adopt legacy draft</button>@endif
    @if($submittable && $record->created_by)<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#journalSubmitModal"><i class="ti ti-send me-1"></i>Submit for approval</button>@endif
    @if($reassignable)<button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#journalReassignModal"><i class="ti ti-user-cog me-1"></i>Reassign</button>@endif
    @if($record->status==='pending_approval' && $isChecker)
      @if($record->workflow_mode==='advanced')<button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#journalApproveModal">Approve journal</button>
      @else<button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#journalPostModal">Approve &amp; post</button>@endif
      @if($isRejecter)<button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#journalRejectModal">Reject</button>@endif
    @endif
    @if($record->status==='approved' && $isPoster)<button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#journalPostModal">Post approved journal</button>@endif
    @if($reversible)<button type="button" class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#journalReverseModal">Prepare reversal</button>@endif
    @if($record->status==='posted')<span class="text-secondary small align-self-center">Posted entries are immutable. Corrections require an approved reversal journal.</span>@endif
  </div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">Workflow history</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>When</th><th>Event</th><th>Actor</th><th>Details</th></tr></thead><tbody>@forelse($events as $event)<tr><td>{{ $event->created_at }}</td><td>{{ ucfirst(str_replace('_',' ',$event->event)) }}</td><td>{{ $event->actor_name??('User #'.$event->actor_id) }}</td><td>{{ $event->note??'—' }}</td></tr>@empty<tr><td colspan="4" class="text-secondary">No workflow events recorded.</td></tr>@endforelse</tbody></table></div></div>
</div>
@if($canManage && $writer && $record->status==='draft' && !$record->created_by)
<div class="modal modal-blur fade" id="journalAdoptModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('accounting.journals.adopt',$record->id) }}">@csrf<div class="modal-header"><h5 class="modal-title">Adopt legacy draft</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p>Older journals lack a recorded maker. You will become the workflow initiator (not the historical creator). As institution owner, you may use the documented owner override to approve or post.</p><label class="form-label">Reason *</label><textarea placeholder="e.g. Supporting invoice missing; attach and resubmit" class="form-control" name="reason" minlength="10" maxlength="1000" required></textarea></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning">Adopt draft</button></div></form></div></div></div>
@endif
@if($submittable && $record->created_by)
<div class="modal modal-blur fade" id="journalSubmitModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('accounting.journals.submit',$record->id) }}">@csrf<div class="modal-header"><h5 class="modal-title">Submit journal for approval</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Assigned checker *</label><select class="form-select" data-journal-select name="assigned_to" required><option value="">Select checker...</option>@foreach($users as $u)@if($isOwner || $u['id']!=$record->created_by)<option value="{{ $u['id'] }}" @selected((int)$record->assigned_to===$u['id'])>{{ $u['label'] }}</option>@endif @endforeach</select>
@if($settings->approval_mode==='advanced' && $settings->separate_poster)<label class="form-label mt-3">Posting user *</label><select class="form-select" data-journal-select name="posting_assignee_id" required><option value="">Select separate posting user...</option>@foreach($users as $u)@if($isOwner || $u['id']!=$record->created_by)<option value="{{ $u['id'] }}">{{ $u['label'] }}</option>@endif @endforeach</select>@endif
<div class="alert alert-info mt-3 mb-0">Submission locks the draft. Standard Maker–Checker separation applies to staff. Institution owners may self-approve/post only with a documented override.</div>
@if($ownerOverride)<label class="form-label mt-3">Owner override reason *</label><textarea class="form-control" name="owner_reason" minlength="10" maxlength="1000" rows="2" required placeholder="Explain why the institution owner is submitting or self-assigning this journal"></textarea>@endif</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Submit</button></div></form></div></div></div>
@endif
@if($reassignable)
<div class="modal modal-blur fade" id="journalReassignModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('accounting.journals.reassign',$record->id) }}">@csrf<div class="modal-header"><h5 class="modal-title">Reassign journal</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Checker *</label><select class="form-select" data-journal-select name="assigned_to" required><option value="">Select checker...</option>@foreach($users as $u)@if($isOwner || $u['id']!=$record->created_by)<option value="{{ $u['id'] }}" @selected((int)$record->assigned_to===$u['id'])>{{ $u['label'] }}</option>@endif @endforeach</select>
@if($record->workflow_mode==='advanced' && $record->requires_separate_poster)<label class="form-label mt-3">Posting user</label><select class="form-select" data-journal-select name="posting_assignee_id"><option value="">Keep existing...</option>@foreach($users as $u)@if($isOwner || $u['id']!=$record->created_by)<option value="{{ $u['id'] }}" @selected((int)$record->posting_assignee_id===$u['id'])>{{ $u['label'] }}</option>@endif @endforeach</select>@endif
<label class="form-label mt-3">Reason *</label><textarea placeholder="e.g. Supporting invoice missing; attach and resubmit" name="reason" class="form-control" required minlength="10" maxlength="1000" rows="3"></textarea></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save assignment</button></div></form></div></div></div>
@endif
@if($record->status==='pending_approval' && $isRejecter)
<div class="modal modal-blur fade" id="journalRejectModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('accounting.journals.reject',$record->id) }}">@csrf<div class="modal-header"><h5 class="modal-title">Reject journal</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Reason for rejection *</label><textarea placeholder="e.g. Supporting invoice missing; attach and resubmit" name="reason" class="form-control" required minlength="10" maxlength="2000" rows="3"></textarea></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Reject &amp; return to maker</button></div></form></div></div></div>
@endif
@if($record->status==='pending_approval' && $isChecker && $record->workflow_mode==='advanced')
<div class="modal modal-blur fade" id="journalApproveModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('accounting.journals.approve',$record->id) }}">@csrf<div class="modal-header"><h5 class="modal-title">Approve journal</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">Approve this balanced journal for posting? This action does not yet change GL balances.
@if($ownerOverride)<div class="alert alert-warning mt-3">Institution owner override: your approval will be recorded in the audit history.</div><label class="form-label">Owner approval reason *</label><textarea placeholder="e.g. Year-end correction approved by the board" class="form-control" name="owner_reason" minlength="10" maxlength="1000" rows="2" required></textarea>@endif</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Confirm approval</button></div></form></div></div></div>
@endif
@if(($record->status==='pending_approval' && $isChecker && $record->workflow_mode==='standard') || ($record->status==='approved' && $isPoster))
<div class="modal modal-blur fade" id="journalPostModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('accounting.journals.post',$record->id) }}">@csrf<div class="modal-header"><h5 class="modal-title">Confirm GL posting</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="alert alert-warning">Posting is irreversible by editing. Balances will change in one database transaction. Corrections require a separate approved reversal.</div><p>Journal <strong>{{ $record->journal_number }}</strong>, debit and credit <strong>{{ $record->total_debit }} {{ $record->currency_code }}</strong>.</p>
@if($ownerOverride)<div class="alert alert-warning">Institution owner override: posting will be recorded in the audit history, including any self-posting or assignment bypass.</div><label class="form-label">Owner posting reason *</label><textarea placeholder="e.g. Year-end correction approved by the board" class="form-control" name="owner_reason" minlength="10" maxlength="1000" rows="2" required></textarea>@endif</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Confirm posting</button></div></form></div></div></div>
@endif
@if($reversible)
<div class="modal modal-blur fade" id="journalReverseModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('accounting.journals.reverse',$record->id) }}">@csrf<div class="modal-header"><h5 class="modal-title">Prepare reversal draft</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="alert alert-info">This creates a new unposted reversal draft. It must be assigned, approved and posted separately.</div><label class="form-label">Reason *</label><textarea placeholder="e.g. Supporting invoice missing; attach and resubmit" name="reason" class="form-control" required minlength="10" maxlength="2000" rows="3"></textarea><label class="form-label mt-3">Reversal posting date *</label><input type="date" name="posting_date" class="form-control" value="{{ today()->toDateString() }}" required></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning">Create reversal draft</button></div></form></div></div></div>
@endif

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
});
</script>
@endpush
@endsection
