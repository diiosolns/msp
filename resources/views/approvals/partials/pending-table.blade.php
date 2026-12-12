<div class="card">
    <div class="card-header">
        <h3 class="card-title">{{ $tableTitle }}</h3>
        <div class="card-actions text-secondary">{{ number_format($records->total()) }} applications</div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter table-striped card-table">
            <thead>
                <tr>
                    <th>Application</th>
                    <th>Branch</th>
                    <th>Product</th>
                    <th>Requested</th>
                    <th>Submitted</th>
                    <th>Status</th>
                    <th>My authority</th>
                    <th class="w-1">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($records as $row)
                    <tr>
                        <td><a class="fw-semibold" href="{{ route('approvals.show', $row->id) }}">{{ $row->application_number }}</a></td>
                        <td>{{ $row->branch_name }}</td>
                        <td>{{ $row->product_name }}</td>
                        <td class="text-nowrap">{{ $row->currency_code }} {{ \App\Support\Ui\Money::text($row->requested_amount, 2) }}</td>
                        <td class="text-secondary text-nowrap">{{ $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d M Y') : '—' }}</td>
                        <td>
                            <span class="badge {{ $row->status === 'submitted' ? 'bg-azure-lt' : 'bg-yellow-lt' }}">{{ str_replace('_', ' ', ucfirst($row->status)) }}</span>
                        </td>
                        <td>
                            @if($row->eligibility['allowed'])
                                <span class="badge bg-green-lt">Eligible · L{{ $row->eligibility['level'] }}</span>
                                @if($row->eligibility['can_approve'])
                                    <div class="small text-secondary">Max {{ $row->currency_code }} {{ \App\Support\Ui\Money::text($row->eligibility['headroom'] ?? $row->eligibility['limit'], 2) }} after client exposure</div>
                                @else
                                    <div class="small text-secondary" style="max-width: 220px">Return/reject only: {{ $row->eligibility['approve_reason'] }}</div>
                                @endif
                            @else
                                <span class="badge bg-secondary-lt">View only</span>
                                <div class="small text-secondary" style="max-width: 220px">{{ $row->eligibility['reason'] }}</div>
                            @endif
                        </td>
                        <td><a class="btn btn-sm btn-outline-primary" href="{{ route('approvals.show', $row->id) }}">Review</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-5">No matching approval tasks.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($records->hasPages())
        <div class="card-footer d-flex justify-content-end">{{ $records->links() }}</div>
    @endif
</div>

```