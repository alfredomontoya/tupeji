@if ($paginator->hasPages())
    <nav class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white px-4 py-3 shadow" aria-label="Paginación">
        <div class="text-sm text-slate-600">
            @if ($paginator->total() > 0)
                Mostrando <span class="font-medium">{{ $paginator->firstItem() }}</span>–<span class="font-medium">{{ $paginator->lastItem() }}</span> de <span class="font-medium">{{ $paginator->total() }}</span>
            @else
                Sin resultados
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="rounded border border-slate-200 px-3 py-1.5 text-sm text-slate-400">Anterior</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">Anterior</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 py-1.5 text-sm text-slate-400">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="rounded bg-slate-900 px-3 py-1.5 text-sm font-medium text-white">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">Siguiente</a>
            @else
                <span class="rounded border border-slate-200 px-3 py-1.5 text-sm text-slate-400">Siguiente</span>
            @endif
        </div>
    </nav>
@endif
