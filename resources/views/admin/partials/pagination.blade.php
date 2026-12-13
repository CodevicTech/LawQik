@if ($paginator->hasPages())
    <nav class="d-flex justify-content-between align-items-center px-3 py-3" aria-label="Pagination">
        <small class="text-muted">
            Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }}
        </small>
        {{ $paginator->onEachSide(1)->links('pagination::bootstrap-5') }}
    </nav>
@else
    <nav class="d-flex justify-content-between align-items-center px-3 py-3" aria-label="Pagination">
        <small class="text-muted">{{ $paginator->count() }} record(s)</small>
    </nav>
@endif
