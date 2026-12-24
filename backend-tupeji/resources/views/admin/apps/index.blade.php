@extends('admin.layout')

@section('title', 'Aplicaciones')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold">Aplicaciones</h1>
        <p class="text-sm text-slate-600">Configura el usuario y la contraseña de RUAT, BSISA y DIPROVE. Las contraseñas se guardan cifradas en la base de datos y el bot las obtiene por API protegida. Al guardar o limpiar, el bot reautentica la aplicación.</p>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        @foreach ($apps as $app => $label)
            @php
                $cred = $credentials->get($app);
            @endphp
            <div class="rounded-lg bg-white p-6 shadow">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-semibold">{{ $label }}</h2>
                    <span class="rounded px-2 py-0.5 text-xs {{ $cred && $cred->username && $cred->password ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">
                        {{ $cred && $cred->username && $cred->password ? 'Configurada en BD' : 'Respaldo .env' }}
                    </span>
                </div>

                <form method="POST" action="{{ route('web.aplicaciones.store', $app) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="mb-1 block text-sm font-medium">Usuario</label>
                        <input name="username" type="text" value="{{ old('username', $cred?->username) }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Contraseña</label>
                        <input name="password" type="password" autocomplete="new-password" placeholder="{{ $cred && $cred->password ? '•••••• (dejar vacía para conservar)' : '' }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <label class="mt-2 flex items-center gap-2 text-xs text-slate-600">
                            <input type="checkbox" onchange="this.form.querySelector('input[name=password]').type = this.checked ? 'text' : 'password'">
                            Mostrar contraseña
                        </label>
                    </div>
                    <button type="submit" class="w-full rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Guardar credenciales</button>
                </form>

                @if ($cred)
                    <form method="POST" action="{{ route('web.aplicaciones.destroy', $app) }}" class="mt-3" onsubmit="return confirm('¿Eliminar credenciales de {{ $label }} de la base de datos? El bot volverá a usar .env.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-xs text-red-700 underline">Limpiar y usar .env</button>
                    </form>
                    <p class="mt-2 text-xs text-slate-500">Última actualización: {{ $cred->updated_at?->format('d/m/y H:i:s') }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endsection
