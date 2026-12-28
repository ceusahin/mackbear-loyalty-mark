@if ($paginator->hasPages())
<nav class="pagination" aria-label="Sayfalama">
    @if ($paginator->onFirstPage())
        <span class="btn outline small disabled">Önceki</span>
    @else
        <a class="btn outline small" href="{{ $paginator->previousPageUrl() }}">Önceki</a>
    @endif
    <span>{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())
        <a class="btn outline small" href="{{ $paginator->nextPageUrl() }}">Sonraki</a>
    @else
        <span class="btn outline small disabled">Sonraki</span>
    @endif
</nav>
@endif
