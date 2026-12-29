@extends('admin.layout')

@section('title', 'Consultas de deuda')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Consultas de deuda (RUAT)</h1>
            <p class="page-subtitle">Snapshots guardados en <code>bot_source_snapshots</code> (source=<strong>deuda</strong>). El JSON completo queda en <code>payload</code>.</p>
        </div>
        <div class="stat-pill">
            <span class="stat-label">Total</span>
            <span class="stat-value">{{ number_format($total) }}</span>
        </div>
    </div>

    <form method="GET" action="{{ route('web.deudas.index') }}" class="filter-bar" role="search" data-auto-search>
        <input type="hidden" name="page" value="1">
        <div class="filter-field filter-grow">
            <label for="q-deudas" class="field-label">Buscar</label>
            <input id="q-deudas" name="q" type="text" value="{{ $q }}" placeholder="Identificador (placa/póliza/COPO) o ID">
        </div>
        <div class="filter-field">
            <label for="per-page-deudas" class="field-label">Por página</label>
            <select id="per-page-deudas" name="per_page" data-auto-submit data-default-value="{{ config('tupeji.pagination_per_page', 10) }}">
                @foreach ($perPageOptions as $size)
                    <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Buscar</button>
            @if ($q !== '')
                <a href="{{ route('web.deudas.index') }}" class="btn btn-ghost">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="listing-region" data-listing-region>
        <div id="admin-listing" data-listing>
            @include('admin.partials.lists.deudas')
        </div>
    </div>
@endsection
