<script>
document.addEventListener('DOMContentLoaded', function () {
    const growth = @json($tenantGrowth['points'] ?? []);
    const revenues = @json($revenueTrend['currencies'] ?? []);
    const chartOptions = {
        chart: { type: 'area', height: 240, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: false } },
        stroke: { width: 2, curve: 'smooth' },
        dataLabels: { enabled: false },
        fill: { type: 'solid', opacity: 0.14 },
        grid: { strokeDashArray: 4 },
        xaxis: { labels: { rotate: -45, hideOverlappingLabels: true } },
        noData: { text: 'No data available' }
    };
    const growthElement = document.getElementById('platform-tenant-growth-chart');
    const revenueElement = document.getElementById('platform-payments-chart');
    if (typeof ApexCharts === 'undefined') {
        document.getElementById('platform-tenant-growth-fallback')?.classList.remove('d-none');
        document.getElementById('platform-payments-fallback')?.classList.remove('d-none');
        return;
    }
    if (growthElement) {
        new ApexCharts(growthElement, {
            ...chartOptions,
            series: [{ name: 'Institutions', data: growth.map(point => Number(point.total || 0)) }],
            xaxis: { ...chartOptions.xaxis, categories: growth.map(point => point.bucket) },
            yaxis: { labels: { formatter: value => Math.round(value).toLocaleString() } }
        }).render();
    }
    if (revenueElement) {
        const select = document.getElementById('platform-revenue-currency');
        const chart = new ApexCharts(revenueElement, { ...chartOptions, series: [], xaxis: { categories: [] } });
        chart.render().then(() => {
            const update = () => {
                const currency = select?.value;
                const rows = revenues[currency] || [];
                chart.updateOptions({
                    series: [{ name: 'Gross payments (' + currency + ')', data: rows.map(row => Number(row.gross_amount || 0)) }],
                    xaxis: { ...chartOptions.xaxis, categories: rows.map(row => row.bucket) },
                    yaxis: { labels: { formatter: value => value.toLocaleString(undefined, { maximumFractionDigits: 2 }) } }
                });
                document.getElementById('platform-payments-fallback')?.classList.toggle('d-none', rows.length > 0);
            };
            select?.addEventListener('change', update);
            update();
        });
    }
});
</script>
