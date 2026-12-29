@extends('admin.layout')

@section('title', 'Vehículos')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Vehículos guardados</h1>
            <p class="page-subtitle">Datos de vehículos almacenados en el backend (snapshot RUAT / sincronizaciones).</p>
        </div>
        <div class="stat-pill">
            <span class="stat-label">Total</span>
            <span class="stat-value">{{ number_format($total) }}</span>
        </div>
    </div>

    <form method="GET" action="{{ route('web.vehiculos.index') }}" class="filter-bar" role="search" data-auto-search>
        <input type="hidden" name="page" value="1">
        <div class="filter-field filter-grow">
            <label for="q-vehiculos" class="field-label">Buscar</label>
            <input id="q-vehiculos" name="q" type="text" value="{{ $q }}" placeholder="Placa, póliza, CI, propietario, marca, chasis...">
        </div>
        <div class="filter-field">
            <label for="per-page-vehiculos" class="field-label">Por página</label>
            <select id="per-page-vehiculos" name="per_page" data-auto-submit data-default-value="{{ config('tupeji.pagination_per_page', 10) }}">
                @foreach ($perPageOptions as $size)
                    <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Buscar</button>
            @if ($q !== '')
                <a href="{{ route('web.vehiculos.index') }}" class="btn btn-ghost">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="listing-region" data-listing-region>
        <div id="admin-listing" data-listing>
            @include('admin.partials.lists.vehiculos')
        </div>
    </div>
@endsection
