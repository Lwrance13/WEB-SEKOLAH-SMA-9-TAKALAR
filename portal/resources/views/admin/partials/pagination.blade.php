@if($paginator->hasPages())
    <nav class="pagination" aria-label="Halaman daftar konten">
        @if($paginator->onFirstPage())
            <span class="muted">Sebelumnya</span>
        @else
            <a class="btn btn-secondary btn-sm" rel="prev" href="{{ $paginator->previousPageUrl() }}">Sebelumnya</a>
        @endif
        <span>Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
        @if($paginator->hasMorePages())
            <a class="btn btn-secondary btn-sm" rel="next" href="{{ $paginator->nextPageUrl() }}">Berikutnya</a>
        @else
            <span class="muted">Berikutnya</span>
        @endif
    </nav>
@endif
