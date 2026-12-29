@extends('admin.layout')

@section('title', 'Aplicaciones')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Aplicaciones</h1>
            <p class="page-subtitle">Configura el usuario y la contraseña de RUAT, BSISA y DIPROVE. Las contraseñas se guardan cifradas en la base de datos y el bot las obtiene por API protegida. Al guardar o limpiar, el bot reautentica la aplicación.</p>
        </div>
    </div>

    <div class="card-grid">
        @foreach ($apps as $app => $label)
            @php
                $cred = $credentials->get($app);
                $configured = $cred && $cred->username && $cred->password;
            @endphp
            <div class="card card-hover">
                <div class="card-header">
                    <h2 class="text-lg font-semibold">{{ $label }}</h2>
                    <span class="badge {{ $configured ? 'badge-success' : 'badge-warning' }}">
                        {{ $configured ? 'Configurada en BD' : 'Respaldo .env' }}
                    </span>
                </div>

                <form method="POST" action="{{ route('web.aplicaciones.store', $app) }}" class="space-y-4">
                    @csrf
                    <div class="field">
                        <label class="field-label">Usuario</label>
                        <input name="username" type="text" value="{{ old('username', $cred?->username) }}">
                    </div>
                    <div class="field">
                        <label class="field-label">Contraseña</label>
                        <input name="password" type="password" autocomplete="new-password" placeholder="{{ $cred && $cred->password ? '•••••• (dejar vacía para conservar)' : '' }}">
                        <label class="checkbox-label">
                            <input type="checkbox" onchange="this.form.querySelector('input[name=password]').type = this.checked ? 'text' : 'password'">
                            Mostrar contraseña
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Guardar credenciales</button>
                </form>

                @if ($cred)
                    <form method="POST" action="{{ route('web.aplicaciones.destroy', $app) }}" class="mt-3" onsubmit="return confirm('¿Eliminar credenciales de {{ $label }} de la base de datos? El bot volverá a usar .env.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-danger">Limpiar y usar .env</button>
                    </form>
                    <p class="mt-2 text-xs text-slate-500">Última actualización: {{ $cred->updated_at?->format('d/m/y H:i:s') }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endsection
