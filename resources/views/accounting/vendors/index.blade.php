@extends('layouts.tenant')
@section('title',$spec['title'])
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div><h2 class="page-title">{{ $spec['title'] }}</h2><div class="text-secondary">Accounting records for your authorized institution and branches.</div></div>
        @if(!empty($spec['write']) && app(\App\Support\TenantAccess::class)->canManage(\App\Services\Accounting\BankingAccess::code($spec['route'],'create')))
            <a class="btn btn-primary" href="{{ route($spec['route'].'.create') }}"><i class="ti ti-plus me-1"></i> New {{ rtrim(strtolower($spec['title']),'s') }}</a>
        @endif
    </div>
    @include('accounting.partials.banking-alerts')
    <div class="card">
        <div class="card-header"><h3 class="card-title">{{ $spec['title'] }} register</h3></div>
        @php
            $filterStatuses=array_key_exists('status',$spec['columns']) ? ['draft'=>'Draft','pending'=>'Pending','active'=>'Active','inactive'=>'Inactive','posted'=>'Posted','approved'=>'Approved','reversed'=>'Reversed','closed'=>'Closed','paid'=>'Paid'] : [];
        @endphp
        @include('accounting.partials.banking-filters')
        <div class="table-responsive">
            <table class="table table-selectable card-table table-vcenter text-nowrap table-hover">
                <thead><tr>@foreach($spec['columns'] as $column=>$heading)<th>{{ $heading }}</th>@endforeach<th class="text-end">Action</th></tr></thead>
                <tbody>
                    @forelse($records as $record)
                        <tr>
                            @foreach($spec['columns'] as $column=>$heading)
                                @php $value=$record->{$column} ?? null; @endphp
                                <td>
                                    @if($column==='status')
                                        <span class="badge bg-{{ in_array($value,['active','posted','approved','paid'],true)?'green':'secondary' }}-lt">{{ ucfirst(str_replace('_',' ',$value??'—')) }}</span>
                                    @elseif(is_bool($value) || in_array($column,['active','allow_manual_posting','is_control_account'],true))
                                        {{ $value ? 'Yes' : 'No' }}
                                    @elseif(in_array($column,['amount','tax_amount','total_debit','total_credit','opening_debit','opening_credit','period_debit','period_credit','closing_debit','closing_credit'],true))
                                        <span class="font-monospace">{{ \App\Support\Ui\Money::text($value, 4) }}</span>
                                    @else
                                        <span title="{{ (string)$value }}">{{ \Illuminate\Support\Str::limit((string)($value??'—'),55) }}</span>
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route($spec['route'].'.show',$record->id) }}">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($spec['columns'])+1 }}" class="text-center text-secondary py-5">No records found for the selected period. Try another date range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('accounting.partials.banking-pagination')
    </div>
</div>
@endsection
