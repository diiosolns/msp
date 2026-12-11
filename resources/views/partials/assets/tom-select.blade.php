{{-- Phase 7B: Tom Select for enhanced selects (bundled with Tabler under assets/tabler/dist/libs/tom-select).
     The previous path under assets/libs/ did not exist, so the selects silently stayed plain. --}}
@once
    @push('styles')
        <link href="{{ asset('assets/tabler/dist/libs/tom-select/dist/css/tom-select.bootstrap5.min.css') }}" rel="stylesheet" />
        <link href="{{ asset('assets/tabler/dist/css/tabler-vendors.min.css') }}" rel="stylesheet" />
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/tabler/dist/libs/tom-select/dist/js/tom-select.base.min.js') }}" defer></script>
    @endpush
@endonce
