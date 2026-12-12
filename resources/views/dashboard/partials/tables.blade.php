<div class="row row-cards">
    @if(in_array($context['group'], ['tenant','branch','loan-officer','client'], true))
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h3 class="card-title">{{ $context['group'] === 'client' ? 'My loan applications' : 'Recent loan applications' }}</h3><span class="ms-auto text-secondary small">Selected period</span></div>
                <div class="table-responsive">
                    <table class="table table-vcenter table-striped card-table text-nowrap">
                        <thead><tr><th>Application</th><th>Requested</th><th>Status</th><th>Created</th></tr></thead>
                        <tbody>
                            @forelse($data['recent'] as $application)
                                <tr>
                                    <td class="fw-medium">{{ $application['application_number'] ?? '#' . $application['id'] }}</td>
                                    <td>{{ isset($application['requested_amount']) ? $context['currency'] . ' ' . \App\Support\Ui\Money::text($application['requested_amount'], 2) : '—' }}</td>
                                    <td><span class="badge bg-azure-lt">{{ str_replace('_', ' ', ucfirst($application['status'] ?? 'Unknown')) }}</span></td>
                                    <td class="text-secondary">{{ $application['created_at'] ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">No accessible applications for this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
    @if(count($data['status_rows']))
        <div class="{{ in_array($context['group'], ['tenant','branch','loan-officer','client'], true) ? 'col-lg-5' : 'col-12' }}">
            <div class="card h-100">
                <div class="card-header"><h3 class="card-title">Portfolio status overview</h3></div>
                <div class="table-responsive">
                    <table class="table table-vcenter table-striped card-table">
                        <thead><tr><th>Status</th><th class="text-end">Records</th></tr></thead>
                        <tbody>
                            @foreach($data['status_rows'] as $row)
                                <tr><td>{{ $row['label'] }}</td><td class="text-end fw-semibold">{{ number_format($row['value']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
