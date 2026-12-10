<div class="card-footer d-flex align-items-center justify-content-between flex-wrap gap-2">
    <span class="text-secondary small">Showing {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} of {{ $records->total() }}</span>
    {{ $records->links() }}
</div>
