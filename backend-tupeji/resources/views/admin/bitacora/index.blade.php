@extends('admin.layout')

@section('title', 'Bitácora de consultas')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold">Bitácora de consultas</h1>
        <p class="text-sm text-slate-600">Registro de cada consulta por usuario, aplicación, dato consultado, fecha y hora.</p>
    </div>

    <form method="GET" action="{{ route('web.bitacora.index') }}" class="mb-6 grid grid-cols-1 gap-3 rounded-lg bg-white p-4 shadow sm:grid-cols-5">
        <div>
            <label class="mb-1 block text-xs font-medium">Usuario</label>
            <input name="usuario" type="text" value="{{ $usuario }}" placeholder="amontoya, público o todos" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium">Filtro</label>
            <select name="filtro" id="filtro" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                <option value="hoy" @selected($filtro === 'hoy')>Hoy</option>
                <option value="mes" @selected($filtro === 'mes')>Este mes</option>
                <option value="fecha" @selected($filtro === 'fecha')>Por fecha (dd/mm/yy)</option>
                <option value="rango" @selected($filtro === 'rango')>Entre fechas (dd/mm/yy)</option>
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium">Fecha</label>
            <input name="fecha" type="text" value="{{ $fecha }}" placeholder="22/12/26" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium">Fecha fin (rango)</label>
            <input name="fecha_fin" type="text" value="{{ $fechaFin }}" placeholder="22/12/26" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="flex items-end">
            <button type="submit" class="w-full rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Consultar</button>
        </div>
    </form>

    @if ($error)
        <div class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif

    @if ($desde)
        <p class="mb-3 text-sm text-slate-600">
            Usuario <strong>{{ $usuario }}</strong> · {{ $logs->count() }} registro(s) ·
            {{ $desde->format('d/m/y H:i:s') }} a {{ $hasta?->format('d/m/y H:i:s') }}
        </p>
    @endif

    <div class="overflow-x-auto rounded-lg bg-white shadow">
        <table class="w-full text-left text-sm">
            <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">ID</th>
                    <th class="px-4 py-3">Usuario</th>
                    <th class="px-4 py-3">Aplicación</th>
                    <th class="px-4 py-3">Dato consultado</th>
                    <th class="px-4 py-3">Comando</th>
                    <th class="px-4 py-3">Estatus</th>
                    <th class="px-4 py-3">Fecha y hora</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($logs as $log)
                    <tr>
                        <td class="px-4 py-3 text-slate-500">{{ $log->id }}</td>
                        <td class="px-4 py-3 font-medium">{{ $log->username ?? $log->user?->username }}</td>
                        <td class="px-4 py-3">{{ $log->aplicacion }}</td>
                        <td class="px-4 py-3">{{ $log->dato_consultado }}</td>
                        <td class="px-4 py-3">{{ $log->comando }}</td>
                        <td class="px-4 py-3">{{ $log->estatus }}</td>
                        <td class="px-4 py-3">{{ $log->fecha_hora?->format('d/m/y H:i:s') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Ingresa un usuario y un filtro para ver la bitácora.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
