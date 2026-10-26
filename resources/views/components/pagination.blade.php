@if ($paginator->hasPages())
    <nav class="pagination" aria-label="{{ $label ?? 'Mentor result pages' }}">
        <p class="pagination-summary">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</p>
        <div class="pagination-controls">
            @if ($paginator->onFirstPage())
                <span class="pagination-link" aria-disabled="true">Previous</span>
            @else
                <a class="pagination-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
            @endif

            <div class="pagination-pages">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="pagination-gap">{{ $element }}</span>
                    @else
                        @foreach ($element as $page => $url)
                            @if ($page === $paginator->currentPage())
                                <span class="pagination-link" aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
                            @else
                                <a class="pagination-link" href="{{ $url }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            @if ($paginator->hasMorePages())
                <a class="pagination-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
            @else
                <span class="pagination-link" aria-disabled="true">Next</span>
            @endif
        </div>
    </nav>
@endif
