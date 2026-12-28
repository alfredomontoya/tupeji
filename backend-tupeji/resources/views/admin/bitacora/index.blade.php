@extends('admin.layout')

@section('title', 'Bitácora de consultas')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold">Bitácora de consultas</h1>
        <p class="text-sm text-slate-600">Registro de cada consulta por usuario, aplicación, dato consultado, fecha y hora. Por defecto muestra <strong>todos</strong> los usuarios (incluye consultas públicas).</p>
    </div>

    @if (! ($bitacoraActiva ?? true))
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-100 px-4 py-3 text-sm text-amber-900">
            <strong>⚠️ Bitácora inactiva</strong> · El bot no está conectado al backend. Las consultas públicas de deuda RUAT siguen funcionando en vivo, pero no se registran aquí hasta que se restablezca la conexión.
        </div>
    @endif

    <form method="GET" action="{{ route('web.bitacora.index') }}" class="mb-6 grid grid-cols-1 gap-3 rounded-lg bg-white p-4 shadow sm:grid-cols-5">
        <div>
            <label class="mb-1 block text-xs font-medium">Usuario</label>
            <input name="usuario" type="text" value="{{ $usuario }}" placeholder="todos, público o username" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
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
        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-lg bg-white p-4 shadow">
                <div class="text-xs uppercase text-slate-500">Total</div>
                <div class="text-2xl font-semibold">{{ $resumen['total'] }}</div>
            </div>
            <div class="rounded-lg bg-white p-4 shadow">
                <div class="text-xs uppercase text-emerald-700">OK</div>
                <div class="text-2xl font-semibold text-emerald-700">{{ $resumen['ok'] }}</div>
            </div>
            <div class="rounded-lg bg-white p-4 shadow">
                <div class="text-xs uppercase text-amber-700">Sin resultado</div>
                <div class="text-2xl font-semibold text-amber-700">{{ $resumen['empty'] }}</div>
            </div>
            <div class="rounded-lg bg-white p-4 shadow">
                <div class="text-xs uppercase text-red-700">Error</div>
                <div class="text-2xl font-semibold text-red-700">{{ $resumen['error'] }}</div>
            </div>
        </div>

        <p class="mb-3 text-sm text-slate-600">
            Usuario <strong>{{ $usuario }}</strong> · {{ $desde->format('d/m/y H:i:s') }} a {{ $hasta?->format('d/m/y H:i:s') }}
            @if ($logs) · página {{ $logs->currentPage() }} de {{ max(1, $logs->lastPage()) }} @endif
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
                @forelse (($logs ?? collect()) as $log)
                    @php
                        $badge = match($log->estatus) {
                            'ok' => 'bg-emerald-100 text-emerald-900',
                            'empty' => 'bg-amber-100 text-amber-900',
                            'error' => 'bg-red-100 text-red-800',
                            default => 'bg-slate-100 text-slate-700',
                        };
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 text-slate-500">{{ $log->id }}</td>
                        <td class="px-4 py-3 font-medium">{{ $log->username ?? $log->user?->username ?? '—' }}</td>
                        <td class="px-4 py-3"><span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium">{{ $log->aplicacion }}</span></td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $log->dato_consultado }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $log->comando }}</td>
                        <td class="px-4 py-3"><span class="rounded px-2 py-0.5 text-xs font-medium {{ $badge }}">{{ $log->estatus }}</span></td>
                        <td class="px-4 py-3 text-slate-600">{{ $log->fecha_hora?->format('d/m/y H:i:s') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Sin registros para el filtro seleccionado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($logs)
        <div class="mt-4">{{ $logs->links('admin.partials.pagination') }}</div>
    @endif
@endsection
