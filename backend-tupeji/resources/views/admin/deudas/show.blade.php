@extends('admin.layout')

@section('title', 'Deuda #'.$snapshot->id)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('web.deudas.index') }}" class="text-sm text-slate-600 hover:text-slate-900">← Volver a consultas de deuda</a>
            <h1 class="mt-2 text-2xl font-semibold">Consulta de deuda #{{ $snapshot->id }}</h1>
            <p class="text-sm text-slate-600">Fuente: <code>bot_source_snapshots</code> · identificador <strong>{{ $snapshot->identificador }}</strong></p>
        </div>
        <div class="rounded-lg bg-white px-4 py-3 shadow text-sm">
            <div><span class="text-slate-500">Consultado:</span> {{ ($snapshot->fetched_at ?? $snapshot->created_at)?->format('d/m/y H:i:s') }}</div>
            <div><span class="text-slate-500">Resultado:</span> {{ $snapshot->result }}</div>
            <div><span class="text-slate-500">Telegram ID:</span> {{ $snapshot->telegram_user_id }}</div>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div class="rounded-lg bg-white p-4 shadow lg:col-span-2">
            <h2 class="mb-3 text-sm font-semibold uppercase text-slate-600">Datos del vehículo (payload.vehiculo)</h2>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @forelse ($vehiculo as $key => $value)
                    @if (is_scalar($value) && $value !== '' && $value !== null)
                        <div class="rounded border border-slate-200 px-3 py-2">
                            <div class="text-xs uppercase text-slate-500">{{ $key }}</div>
                            <div class="text-sm font-medium break-words">{{ $value }}</div>
                        </div>
                    @endif
                @empty
                    <p class="text-sm text-slate-500">Sin datos de vehículo en el payload.</p>
                @endforelse
            </div>
        </div>
        <div class="rounded-lg bg-white p-4 shadow">
            <h2 class="mb-3 text-sm font-semibold uppercase text-slate-600">Resumen</h2>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs uppercase text-slate-500">Criterio</dt><dd class="font-medium">{{ $payload['criterio'] ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Identificador</dt><dd class="font-medium font-mono">{{ $payload['identificador'] ?? $snapshot->identificador }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Total</dt><dd class="text-lg font-semibold">{{ isset($payload['total']) && $payload['total'] !== '' ? 'Bs. '.$payload['total'] : '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Placa duplicada</dt><dd class="font-medium">{{ !empty($payload['placa_duplicada']) ? 'Sí' : 'No' }}</dd></div>
            </dl>
        </div>
    </div>

    <div class="mb-6 rounded-lg bg-white shadow overflow-x-auto">
        <div class="border-b px-4 py-3">
            <h2 class="text-sm font-semibold uppercase text-slate-600">Detalle de deudas (payload.deudas)</h2>
        </div>
        <table class="w-full min-w-[900px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">Gestión</th>
                    <th class="px-4 py-3">Detalle</th>
                    <th class="px-4 py-3">Importe</th>
                    <th class="px-4 py-3">Descuento</th>
                    <th class="px-4 py-3">A pagar</th>
                    <th class="px-4 py-3">Condonaciones</th>
                    <th class="px-4 py-3">Importe final</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($deudas as $fila)
                    @php $fila = is_array($fila) ? $fila : []; @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">{{ $fila['gestion'] ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $fila['detalle'] ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $fila['importe_determinado'] ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $fila['descuento'] ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $fila['importe_a_pagar'] ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $fila['condonaciones_otros'] ?? '—' }}</td>
                        <td class="px-4 py-3 font-medium">{{ $fila['importe_final'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Sin filas de deuda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (!empty($payload['notas']) && is_array($payload['notas']))
        <div class="mb-6 rounded-lg bg-white p-4 shadow">
            <h2 class="mb-2 text-sm font-semibold uppercase text-slate-600">Notas</h2>
            <ul class="list-disc pl-5 text-sm text-slate-700 space-y-1">
                @foreach ($payload['notas'] as $nota)
                    <li>{{ is_scalar($nota) ? $nota : json_encode($nota, JSON_UNESCAPED_UNICODE) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <details class="rounded-lg bg-white p-4 shadow">
        <summary class="cursor-pointer text-sm font-semibold text-slate-700">Ver payload JSON completo</summary>
        <pre class="mt-3 overflow-x-auto rounded bg-slate-50 p-3 text-xs text-slate-800">{{ json_encode($payload, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
    </details>
@endsection
