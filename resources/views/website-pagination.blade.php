@if ($paginator->hasPages())
    <nav class="pagination-simple" aria-label="Pagination">
        @if ($paginator->previousPageUrl())<a class="button button-light" href="{{ $paginator->previousPageUrl() }}">← Previous</a>@endif
        @if ($paginator->nextPageUrl())<a class="button button-light" href="{{ $paginator->nextPageUrl() }}">Next →</a>@endif
    </nav>
@endif
