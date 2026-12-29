@extends('admin.layout')

@section('title', 'Usuarios y roles')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Usuarios y roles</h1>
            <p class="page-subtitle">Roles: admin (acceso total), bsisa, ruat, diprove. Un usuario puede tener varios roles.</p>
        </div>
        <a href="{{ route('web.usuarios.create') }}" class="btn btn-primary">+ Nuevo usuario</a>
    </div>

    <form method="GET" action="{{ route('web.usuarios.index') }}" class="filter-bar" role="search" data-auto-search>
        <input type="hidden" name="page" value="1">
        <div class="filter-field filter-grow">
            <label for="q-usuarios" class="field-label">Buscar</label>
            <input id="q-usuarios" type="text" name="q" value="{{ $q }}" placeholder="Buscar por nombre, grado, CI, usuario o teléfono">
        </div>
        <div class="filter-field">
            <label for="per-page-usuarios" class="field-label">Por página</label>
            <select id="per-page-usuarios" name="per_page" data-auto-submit data-default-value="{{ config('tupeji.pagination_per_page', 10) }}">
                @foreach ($perPageOptions as $size)
                    <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Buscar</button>
            @if ($q !== '')
                <a href="{{ route('web.usuarios.index') }}" class="btn btn-ghost">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="listing-region" data-listing-region>
        <div id="admin-listing" data-listing>
            @include('admin.partials.lists.usuarios')
        </div>
    </div>
@endsection
