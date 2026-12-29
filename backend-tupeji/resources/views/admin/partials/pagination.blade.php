@if ($paginator->hasPages())
    <nav class="pagination-bar" aria-label="Paginación">
        <div class="pagination-info">
            @if ($paginator->total() > 0)
                Mostrando <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> de <strong>{{ $paginator->total() }}</strong>
            @else
                Sin resultados
            @endif
        </div>
        <div class="pagination-controls">
            @if ($paginator->onFirstPage())
                <span class="page-btn is-disabled" aria-disabled="true">{{ __('pagination.previous') }}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="page-btn" rel="prev">{{ __('pagination.previous') }}</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="page-ellipsis" aria-hidden="true">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="page-btn is-current" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="page-btn page-number" aria-label="Página {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="page-btn" rel="next">{{ __('pagination.next') }}</a>
            @else
                <span class="page-btn is-disabled" aria-disabled="true">{{ __('pagination.next') }}</span>
            @endif
        </div>
    </nav>
@endif
