@extends('admin.layout')

@section('title', $user->exists ? 'Editar usuario' : 'Nuevo usuario')

@section('content')
    <div class="page-header">
        <h1 class="page-title">{{ $user->exists ? 'Editar usuario: '.$user->username : 'Nuevo usuario' }}</h1>
        <a href="{{ route('web.usuarios.index') }}" class="btn btn-ghost">Volver</a>
    </div>

    <form method="POST" action="{{ $user->exists ? route('web.usuarios.update', $user) : route('web.usuarios.store') }}" class="card form-card space-y-6">
        @csrf
        @if ($user->exists)
            @method('PUT')
        @endif

        <div class="form-grid">
            <div class="field">
                <label class="field-label" for="nombres">Nombres *</label>
                <input id="nombres" name="nombres" type="text" value="{{ old('nombres', $user->nombres) }}" required>
            </div>
            <div class="field">
                <label class="field-label" for="grado">Grado</label>
                <input id="grado" name="grado" type="text" value="{{ old('grado', $user->grado) }}" placeholder="Ej. Sgto, Cabo, Subteniente">
            </div>
            <div class="field">
                <label class="field-label" for="ci">Cédula de identidad *</label>
                <input id="ci" name="ci" type="text" value="{{ old('ci', $user->ci) }}" required>
            </div>
            <div class="field">
                <label class="field-label" for="telefono">Teléfono</label>
                <input id="telefono" name="telefono" type="text" value="{{ old('telefono', $user->telefono) }}">
            </div>
            <div class="field">
                <label class="field-label" for="direccion">Dirección</label>
                <input id="direccion" name="direccion" type="text" value="{{ old('direccion', $user->direccion) }}">
            </div>
            <div class="field">
                <label class="field-label" for="fecha_nacimiento">Fecha de nacimiento</label>
                <input id="fecha_nacimiento" name="fecha_nacimiento" type="date" value="{{ old('fecha_nacimiento', $user->fecha_nacimiento?->format('Y-m-d')) }}">
            </div>
            <div class="field">
                <label class="field-label" for="username">Usuario (acceso backend y bot) *</label>
                <input id="username" name="username" type="text" value="{{ old('username', $user->username) }}" required>
            </div>
            <div class="field">
                <label class="field-label" for="password">Contraseña {{ $user->exists ? '(dejar vacía para no cambiar)' : '*' }}</label>
                <input id="password" name="password" type="password" {{ $user->exists ? '' : 'required' }}>
            </div>
            <div class="field">
                <label class="field-label" for="estado">Estado</label>
                <select id="estado" name="estado">
                    @foreach (['aprobado', 'pendiente', 'rechazado'] as $estado)
                        <option value="{{ $estado }}" @selected(old('estado', $user->estado ?? 'aprobado') === $estado)>{{ $estado }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <p class="mb-2 text-sm font-medium">Roles asignados</p>
            <div class="role-grid">
                @foreach ($roles as $role)
                    <label class="role-option">
                        <input type="checkbox" name="roles[]" value="{{ $role->slug }}"
                            @checked(in_array($role->slug, old('roles', $selectedRoles), true))>
                        <span>{{ $role->slug }}</span>
                        <span class="text-xs text-slate-500">{{ $role->nombre }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="form-footer">
            <a href="{{ route('web.usuarios.index') }}" class="btn btn-ghost">Cancelar</a>
            <button type="submit" class="btn btn-primary">Guardar</button>
        </div>
    </form>
@endsection
