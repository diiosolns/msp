<div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="text-secondary small">Showing {{ $records->firstItem() ?? 0 }} to {{ $records->lastItem() ?? 0 }} of {{ $records->total() }} entries</div>
    {{ $records->links() }}
</div>
