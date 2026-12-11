@extends('layouts.tenant')
@section('title','Holds details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><div><h2 class="page-title">Holds details</h2><p class="text-secondary mb-0">Record #{{ $record->id }}</p></div><div class="d-flex gap-2"><a href="{{ route('savings.holds.index') }}" class="btn btn-outline-secondary">Back to register</a>@if($record->status==='active' && $canManage && (int)$record->placed_by !== (int)auth()->id() && Route::has('savings.holds.release'))<form method="POST" action="{{ route('savings.holds.release',$record->id) }}" class="d-flex gap-2">@csrf<input name="note" class="form-control" maxlength="1000" placeholder="Release note"><button class="btn btn-primary" onclick="return confirm('Release these held funds?')">Release hold</button></form>@endif</div></div>
    @include('savings._alerts')
    @include('savings._details',['fields'=>[
            'Account' => $record->savingsAccount?->account_number,
            'Reason' => $record->reason,
            'Amount' => $record->amount,
            'Placed by' => $record->placed_by,
            'Placed at' => $record->placed_at?->format("Y-m-d H:i"),
            'Released by' => $record->released_by,
            'Released at' => $record->released_at?->format("Y-m-d H:i"),
            'Expires at' => $record->expires_at?->format("Y-m-d H:i"),
            'Release note' => $record->release_note,
            'Status' => $record->status === 'active' && $record->expires_at && $record->expires_at->isPast() ? 'expired (applied at next account use)' : $record->status
    ]])

</div>
@endsection
