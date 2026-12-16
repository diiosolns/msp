{{-- Enhances x-ui.select: Tom Select type-to-filter on select[data-searchable], and the "Other (type it)" box.
     Tom Select itself is loaded only by pages that have a searchable select (x-ui.select includes it then). --}}
@once
    @push('scripts')
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            function enhance(root) {
                (root || document).querySelectorAll('select[data-other-target]').forEach(function (el) {
                    if (el.dataset.otherBound) return;
                    el.dataset.otherBound = '1';
                    var box = document.getElementById(el.dataset.otherTarget);
                    var sync = function () {
                        if (!box) return;
                        var other = el.value === '__other__';
                        box.classList.toggle('d-none', !other);
                        box.required = other && el.required;
                        if (other) box.focus();
                    };
                    el.addEventListener('change', sync);
                });
                if (!window.TomSelect) return;
                (root || document).querySelectorAll('select[data-searchable]').forEach(function (el) {
                    if (el.tomselect) return;
                    new TomSelect(el, {
                        create: false,
                        allowEmptyOption: true,
                        maxOptions: null,
                        copyClassesToDropdown: false,
                        dropdownParent: 'body'
                    });
                });
            }
            window.mspEnhanceSelects = enhance;
            enhance(document);
        });
        </script>
    @endpush
@endonce
