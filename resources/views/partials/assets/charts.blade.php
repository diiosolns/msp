{{-- Phase 7B: ApexCharts for the pages that draw charts. Include from the page (or a partial it renders); @once
     keeps it to one copy however many charts the page has. Initialisers listen for DOMContentLoaded, which fires
     after deferred scripts, and fall back to a text notice when the library is unavailable. --}}
@once
    @push('styles')
        <link href="{{ asset('assets/tabler/dist/css/tabler-vendors.min.css') }}" rel="stylesheet" />
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/tabler/dist/libs/apexcharts/dist/apexcharts.min.js') }}" defer></script>
    @endpush
@endonce
