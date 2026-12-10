<div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div class="text-secondary">Showing <strong>{{ $records->firstItem() ?? 0 }}</strong>–<strong>{{ $records->lastItem() ?? 0 }}</strong> of <strong>{{ $records->total() }}</strong> entries</div>
  <div>{{ $records->onEachSide(1)->links() }}</div>
</div>
