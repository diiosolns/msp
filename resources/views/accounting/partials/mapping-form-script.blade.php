{{-- GL mapping forms: shows the usual debit/credit for the chosen event and offers only products of the chosen type.
     Expects selects with ids field-source_event, field-product_type and field-product_id (or the $prefix given). --}}
@php($prefix = $prefix ?? 'field-')
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var hints = @json($hints);
    var event = document.getElementById(@json($prefix . 'source_event'));
    var hint = document.getElementById(@json(($hintId ?? 'source-event-hint')));
    if (event && hint) {
        event.addEventListener('change', function () { hint.textContent = hints[event.value] || hint.dataset.default || ''; });
    }
    var type = document.getElementById(@json($prefix . 'product_type'));
    var product = document.getElementById(@json($prefix . 'product_id'));
    if (!type || !product) return;
    var sync = function () {
        product.disabled = !type.value;
        product.querySelectorAll('optgroup').forEach(function (group) {
            var match = group.dataset.productType === type.value;
            group.disabled = !match;
            group.hidden = !match;
            if (!match) group.querySelectorAll('option').forEach(function (o) { o.selected = false; });
        });
    };
    type.addEventListener('change', sync);
    sync();
});
</script>
@endpush
