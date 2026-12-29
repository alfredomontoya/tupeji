@extends('admin.layout')

@section('title', 'Bitácora de consultas')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Bitácora de consultas</h1>
            <p class="page-subtitle">Registro de cada consulta por usuario, aplicación, dato consultado, fecha y hora. Por defecto muestra <strong>todos</strong> los usuarios (incluye consultas públicas).</p>
        </div>
    </div>

    @if (! ($bitacoraActiva ?? true))
        <div class="alert alert-warning" role="status">
            <strong>⚠️ Bitácora inactiva</strong> · El bot no está conectado al backend. Las consultas públicas de deuda RUAT siguen funcionando en vivo, pero no se registran aquí hasta que se restablezca la conexión.
        </div>
    @endif

    <form method="GET" action="{{ route('web.bitacora.index') }}" class="filter-bar filter-grid" role="search" data-auto-search>
        <input type="hidden" name="page" value="1">
        <div class="filter-field">
            <label for="usuario-bitacora" class="field-label">Usuario</label>
            <input id="usuario-bitacora" name="usuario" type="text" value="{{ $usuario }}" placeholder="todos, público o username" data-default-value="todos">
        </div>
        <div class="filter-field">
            <label for="filtro" class="field-label">Filtro</label>
            <select name="filtro" id="filtro" data-auto-submit data-default-value="hoy">
                <option value="hoy" @selected($filtro === 'hoy')>Hoy</option>
                <option value="mes" @selected($filtro === 'mes')>Este mes</option>
                <option value="fecha" @selected($filtro === 'fecha')>Por fecha (dd/mm/yy)</option>
                <option value="rango" @selected($filtro === 'rango')>Entre fechas (dd/mm/yy)</option>
            </select>
        </div>
        <div class="filter-field">
            <label for="fecha" class="field-label">Fecha</label>
            <input id="fecha" name="fecha" type="text" value="{{ $fecha }}" placeholder="22/12/26">
        </div>
        <div class="filter-field">
            <label for="fecha_fin" class="field-label">Fecha fin (rango)</label>
            <input id="fecha_fin" name="fecha_fin" type="text" value="{{ $fechaFin }}" placeholder="22/12/26">
        </div>
        <div class="filter-field">
            <label for="per-page-bitacora" class="field-label">Por página</label>
            <select id="per-page-bitacora" name="per_page" data-auto-submit data-default-value="{{ config('tupeji.pagination_per_page', 10) }}">
                @foreach ($perPageOptions as $size)
                    <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Consultar</button>
        </div>
    </form>

    <div class="listing-region" data-listing-region>
        <div id="admin-listing" data-listing>
            @include('admin.partials.lists.bitacora')
        </div>
    </div>
@endsection
