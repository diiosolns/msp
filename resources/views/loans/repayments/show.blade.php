@extends('layouts.tenant')
@section('title', 'Repayment '.$record->receipt_number)
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Loans / Repayments</div><h2 class="page-title">{{ $record->receipt_number }}</h2><div class="text-secondary mt-1">Repayment details and installment allocations</div></div><div class="col-auto ms-auto"><a class="btn btn-outline-secondary" href="{{ route('loans.repayments.index') }}">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($record->status==='pending')<div class="alert alert-warning">This repayment is pending confirmation. No installment allocations or loan balance updates have been made.</div>@endif
    <div class="row row-cards mb-3"><div class="col-lg-8"><div class="card"><div class="card-header"><h3 class="card-title">Repayment Information</h3><span class="badge ms-auto {{ $record->status==='posted'?'bg-green-lt':'bg-secondary-lt' }}">{{ ucfirst($record->status) }}</span></div><div class="card-body"><div class="row g-3">
        @foreach(['Receipt Number'=>$record->receipt_number,'Loan Number'=>$record->loan?->loan_number,'Currency'=>$record->currency_code,'Amount'=>\App\Support\Ui\Money::text($record->amount, 4),'Payment Method'=>ucwords(str_replace('_',' ',$record->payment_method)),'Value Date'=>$record->value_date?->format('d M Y'),'Received At'=>$record->received_at?->format('d M Y H:i'),'Received By'=>$record->receivedBy?->name ?? $record->received_by,'Payment Transaction ID'=>$record->payment_transaction_id,'Journal Entry ID'=>$record->journal_entry_id,'Idempotency Key'=>$record->idempotency_key,'Reversed By Repayment'=>$record->reversedByRepayment?->receipt_number] as $label=>$value)
            <div class="col-sm-6"><div class="text-secondary small">{{ $label }}</div><div class="fw-medium text-break">{{ $value ?: '—' }}</div></div>
        @endforeach
        @if($record->reversal_reason)<div class="col-12"><div class="text-secondary small">Reversal Reason</div><div>{{ $record->reversal_reason }}</div></div>@endif
    </div></div></div></div>
    <div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">Loan Account</h3></div><div class="card-body"><div class="h3">{{ $record->loan?->loan_number ?? '—' }}</div><div class="text-secondary mb-3">{{ $record->loan?->client?->business_name ?: trim(($record->loan?->client?->first_name ?? '').' '.($record->loan?->client?->last_name ?? '')) }}</div><div class="text-secondary small">Outstanding Principal</div><div class="h3">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->loan?->principal_outstanding ?? 0, 4) }}</div>@if(Route::has('loans.accounts.show'))<a class="btn btn-outline-primary w-100" href="{{ route('loans.accounts.show',$record->loan_id) }}">View Loan Account</a>@endif</div></div></div>
    </div>
    <div class="card"><div class="card-header"><h3 class="card-title">Allocation Breakdown</h3>@if(Route::has('loans.allocations.index'))<div class="card-actions"><a href="{{ route('loans.allocations.index',['repayment_id'=>$record->id]) }}">Open Allocation Register</a></div>@endif</div>
        <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Order</th><th>Installment</th><th>Due Date</th><th>Component</th><th class="text-end">Amount</th><th class="text-end">Details</th></tr></thead><tbody>
            @forelse($record->loanRepaymentAllocations->sortBy('allocation_order') as $allocation)
            <tr><td>{{ $allocation->allocation_order }}</td><td>{{ $allocation->schedule?->installment_number ?? '—' }}</td><td>{{ $allocation->schedule?->due_date?->format('d M Y') ?? '—' }}</td><td>{{ ucfirst($allocation->component) }}</td><td class="text-end">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($allocation->amount, 4) }}</td><td class="text-end">@if(Route::has('loans.allocations.show'))<a class="btn btn-sm btn-outline-primary" href="{{ route('loans.allocations.show',$allocation->id) }}">View</a>@endif</td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-4">No allocations recorded.</td></tr>@endforelse
        </tbody></table></div>
    </div>
    @if($record->status === 'posted' && !$record->reversed_by_repayment_id && app(\App\Support\TenantAccess::class)->canManage('loans.repayments.reverse', (int) $record->branch_id))
    <div class="card mt-3"><div class="card-header"><h3 class="card-title">Reverse repayment</h3></div><div class="card-body">
        @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        <p class="text-secondary">Reversing drafts a compensating journal for this receipt in Accounting. An independent checker approves and posts it; posting rolls the allocations, balances and loan status back exactly once. Only the latest posted receipt of a loan can be reversed. If the reversal journal is already posted, this action applies it.</p>
        <form method="POST" action="{{ route('loans.repayments.reverse', $record->id) }}" onsubmit="return confirm('Reverse this repayment?');">@csrf
            <div class="mb-3"><label class="form-label required" for="reverse-reason">Reason</label><textarea placeholder="e.g. Receipt entered on the wrong loan" id="reverse-reason" name="reason" class="form-control" rows="3" minlength="10" maxlength="1000" required>{{ old('reason') }}</textarea></div>
            <button type="submit" class="btn btn-danger">Reverse repayment</button>
        </form>
    </div></div>
    @endif
</div></div>
@endsection
