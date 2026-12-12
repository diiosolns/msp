@extends('layouts.tenant')
@section('title','Payment refunds')
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Payment refunds</h2><p class="text-secondary mb-0">Track refund requests, approvals, and confirmed settlement.</p></div><div class="col-auto ms-auto">@if($canWrite ?? false)<a href="{{ route('payments.refunds.create') }}" class="btn btn-primary">New refund</a>@endif</div></div></div>
<div class="card"><div class="card-header"><h3 class="card-title">Payment refunds register</h3></div>
@include('payments.partials.filters', ['statuses'=>["pending"=>"Pending","approved"=>"Approved","processing"=>"Processing","completed"=>"Completed","rejected"=>"Rejected","failed"=>"Failed"]])
@php($columns=["Refund"=>"refund_reference","Payment ID"=>"payment_transaction_id","Amount"=>"amount","Status"=>"status","Requested"=>"created_at","Processed"=>"processed_at"])
<div class="table-responsive"><table class="table table-vcenter card-table table-striped text-nowrap"><thead><tr>@foreach(array_keys($columns) as $heading)<th>{{ $heading }}</th>@endforeach<th class="text-end">Actions</th></tr></thead><tbody>
@forelse($records as $record)<tr>
@foreach($columns as $heading=>$key)
<td>
@if($key==='enabled' || $key==='signature_valid')<span class="badge {{ $record->$key ? 'bg-success-lt' : 'bg-danger-lt' }}">{{ $record->$key ? 'Yes' : 'No' }}</span>
@elseif(in_array($key,['status','processing_status']))<span class="badge {{ in_array($record->$key,['completed','approved','processed'],true)?'bg-success-lt':(in_array($record->$key,['failed','rejected'],true)?'bg-danger-lt':'bg-warning-lt') }}">{{ ucfirst(str_replace('_',' ',(string)$record->$key)) }}</span>
@elseif(in_array($key,['amount','expected_amount','settled_amount','difference'],true)){{ \App\Support\Ui\Money::text($record->$key, 4) }}
@elseif(in_array($key,['initiated_at','received_at','processed_at','reconciliation_date','created_at'],true)){{ $record->$key ? \Illuminate\Support\Carbon::parse($record->$key)->format('d M Y H:i') : '—' }}
@else{{ $record->$key ?? '—' }}@endif
</td>@endforeach
<td class="text-end"><a href="{{ route('payments.refunds.show',$record->id) }}" class="btn btn-sm btn-outline-primary">View</a></td>
</tr>@empty<tr><td colspan="{{ count($columns)+1 }}" class="text-center text-secondary py-4">No matching records found.</td></tr>@endforelse
</tbody></table></div>
@include('payments.partials.pagination')
</div></div>
@endsection
