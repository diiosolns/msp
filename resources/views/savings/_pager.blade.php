<div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="text-secondary">Showing {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} of {{ $records->total() }} entries</span>
    {{ $records->onEachSide(1)->links() }}
</div>
