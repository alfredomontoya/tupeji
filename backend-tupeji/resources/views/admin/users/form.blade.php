@extends('admin.layout')

@section('title', $user->exists ? 'Editar usuario' : 'Nuevo usuario')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-2xl font-semibold">{{ $user->exists ? 'Editar usuario: '.$user->username : 'Nuevo usuario' }}</h1>
        <a href="{{ route('web.usuarios.index') }}" class="text-sm text-slate-600 underline">Volver</a>
    </div>

    <form method="POST" action="{{ $user->exists ? route('web.usuarios.update', $user) : route('web.usuarios.store') }}" class="max-w-3xl space-y-6 rounded-lg bg-white p-6 shadow">
        @csrf
        @if ($user->exists)
            @method('PUT')
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-medium">Nombres *</label>
                <input name="nombres" type="text" value="{{ old('nombres', $user->nombres) }}" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Grado</label>
                <input name="grado" type="text" value="{{ old('grado', $user->grado) }}" placeholder="Ej. Sgto, Cabo, Subteniente" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Cédula de identidad *</label>
                <input name="ci" type="text" value="{{ old('ci', $user->ci) }}" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Teléfono</label>
                <input name="telefono" type="text" value="{{ old('telefono', $user->telefono) }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Dirección</label>
                <input name="direccion" type="text" value="{{ old('direccion', $user->direccion) }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Fecha de nacimiento</label>
                <input name="fecha_nacimiento" type="date" value="{{ old('fecha_nacimiento', $user->fecha_nacimiento?->format('Y-m-d')) }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Usuario (acceso backend y bot) *</label>
                <input name="username" type="text" value="{{ old('username', $user->username) }}" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Contraseña {{ $user->exists ? '(dejar vacía para no cambiar)' : '*' }}</label>
                <input name="password" type="password" {{ $user->exists ? '' : 'required' }} class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Estado</label>
                <select name="estado" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    @foreach (['aprobado', 'pendiente', 'rechazado'] as $estado)
                        <option value="{{ $estado }}" @selected(old('estado', $user->estado ?? 'aprobado') === $estado)>{{ $estado }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <p class="mb-2 text-sm font-medium">Roles asignados</p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ($roles as $role)
                    <label class="flex items-center gap-2 rounded border border-slate-200 px-3 py-2 text-sm">
                        <input type="checkbox" name="roles[]" value="{{ $role->slug }}"
                            @checked(in_array($role->slug, old('roles', $selectedRoles), true))>
                        <span>{{ $role->slug }}</span>
                        <span class="text-xs text-slate-500">{{ $role->nombre }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('web.usuarios.index') }}" class="rounded border border-slate-300 px-4 py-2 text-sm">Cancelar</a>
            <button type="submit" class="rounded bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800">Guardar</button>
        </div>
    </form>
@endsection
