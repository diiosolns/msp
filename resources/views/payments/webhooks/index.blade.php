@extends('layouts.tenant')
@section('title','Webhook events')
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Webhook events</h2><p class="text-secondary mb-0">Inspect incoming provider events, signature verification, and processing results.</p></div><div class="col-auto ms-auto"></div></div></div>
<div class="card"><div class="card-header"><h3 class="card-title">Webhook events register</h3></div>
@include('payments.partials.filters', ['statuses'=>["pending"=>"Pending","processed"=>"Processed","failed"=>"Failed"], 'providers'=>true, 'providerOptions'=>$providerOptions ?? []])
@php($columns=["Provider"=>"provider","Event ID"=>"provider_event_id","Type"=>"event_type","Signature valid"=>"signature_valid","Processing"=>"processing_status","Received"=>"received_at"])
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
<td class="text-end"><a href="{{ route('payments.webhooks.show',$record->id) }}" class="btn btn-sm btn-outline-primary">View</a></td>
</tr>@empty<tr><td colspan="{{ count($columns)+1 }}" class="text-center text-secondary py-4">No matching records found.</td></tr>@endforelse
</tbody></table></div>
@include('payments.partials.pagination')
</div></div>
@endsection
