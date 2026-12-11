@if(in_array($context['group'], ['tenant','branch','loan-officer'], true))
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Loan application activity</h3><div class="card-actions text-secondary">New applications by day</div></div>
        <div class="card-body">
            @if(count($data['trend']))
                <div id="tenant-dashboard-applications-chart" style="min-height: 210px" role="img" aria-label="Daily loan application counts"></div>
                <div id="tenant-dashboard-chart-fallback" class="small text-secondary d-none">Chart library unavailable. The daily counts are included in the authorized CSV export.</div>
            @else
                <div class="text-secondary py-4 text-center">No application activity in the selected period.</div>
            @endif
        </div>
    </div>
    @if(count($data['trend']))
        @include('partials.assets.charts')
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    const chart = document.getElementById('tenant-dashboard-applications-chart');
                    if (!chart) return;
                    if (!window.ApexCharts) {
                        chart.classList.add('d-none');
                        document.getElementById('tenant-dashboard-chart-fallback')?.classList.remove('d-none');
                        return;
                    }
                    new ApexCharts(chart, {
                        chart: { type: 'area', height: 210, toolbar: { show: false }, fontFamily: 'inherit' },
                        series: [{ name: 'Applications', data: @json(array_column($data['trend'], 'count')) }],
                        xaxis: { categories: @json(array_column($data['trend'], 'date')), labels: { rotate: -45 } },
                        stroke: { curve: 'smooth', width: 2 }, dataLabels: { enabled: false },
                        colors: ['#206bc4'], fill: { opacity: .14 }, noData: { text: 'No data' }
                    }).render();
                });
            </script>
        @endpush
    @endif
@endif
