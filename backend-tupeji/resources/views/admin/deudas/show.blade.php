@extends('admin.layout')

@section('title', 'Deuda #'.$snapshot->id)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('web.deudas.index') }}" class="link-action inline-flex items-center gap-1">
                @include('admin.partials.icon', ['name' => 'back'])
                Volver a consultas de deuda
            </a>
            <h1 class="page-title mt-2">Consulta de deuda #{{ $snapshot->id }}</h1>
            <p class="page-subtitle">Fuente: <code>bot_source_snapshots</code> · identificador <strong>{{ $snapshot->identificador }}</strong></p>
        </div>
        <div class="card detail-meta text-sm">
            <div><span class="text-slate-500">Consultado:</span> {{ ($snapshot->fetched_at ?? $snapshot->created_at)?->format('d/m/y H:i:s') }}</div>
            <div><span class="text-slate-500">Resultado:</span> {{ $snapshot->result }}</div>
            <div><span class="text-slate-500">Telegram ID:</span> {{ $snapshot->telegram_user_id }}</div>
        </div>
    </div>

    <div class="card-grid card-grid-2 mb-6">
        <div class="card">
            <h2 class="section-title">Datos del vehículo (payload.vehiculo)</h2>
            <div class="data-grid">
                @forelse ($vehiculo as $key => $value)
                    @if (is_scalar($value) && $value !== '' && $value !== null)
                        <div class="data-item">
                            <div class="text-xs uppercase text-slate-500">{{ $key }}</div>
                            <div class="text-sm font-medium break-words">{{ $value }}</div>
                        </div>
                    @endif
                @empty
                    <p class="text-sm text-slate-500">Sin datos de vehículo en el payload.</p>
                @endforelse
            </div>
        </div>
        <div class="card">
            <h2 class="section-title">Resumen</h2>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs uppercase text-slate-500">Criterio</dt><dd class="font-medium">{{ $payload['criterio'] ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Identificador</dt><dd class="font-medium font-mono">{{ $payload['identificador'] ?? $snapshot->identificador }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Total</dt><dd class="text-lg font-semibold">{{ isset($payload['total']) && $payload['total'] !== '' ? 'Bs. '.$payload['total'] : '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Placa duplicada</dt><dd class="font-medium">{{ !empty($payload['placa_duplicada']) ? 'Sí' : 'No' }}</dd></div>
            </dl>
        </div>
    </div>

    <div class="card table-card mb-6">
        <div class="card-header">
            <h2 class="section-title">Detalle de deudas (payload.deudas)</h2>
        </div>
        <table class="responsive-table w-full text-left text-sm">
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
                        <td class="px-4 py-3" data-label="Gestión">{{ $fila['gestion'] ?? '—' }}</td>
                        <td class="px-4 py-3" data-label="Detalle">{{ $fila['detalle'] ?? '—' }}</td>
                        <td class="px-4 py-3" data-label="Importe">{{ $fila['importe_determinado'] ?? '—' }}</td>
                        <td class="px-4 py-3" data-label="Descuento">{{ $fila['descuento'] ?? '—' }}</td>
                        <td class="px-4 py-3" data-label="A pagar">{{ $fila['importe_a_pagar'] ?? '—' }}</td>
                        <td class="px-4 py-3" data-label="Condonaciones">{{ $fila['condonaciones_otros'] ?? '—' }}</td>
                        <td class="px-4 py-3 font-medium" data-label="Importe final">{{ $fila['importe_final'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Sin filas de deuda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (!empty($payload['notas']) && is_array($payload['notas']))
        <div class="card mb-6">
            <h2 class="section-title">Notas</h2>
            <ul class="list-disc pl-5 text-sm text-slate-700 space-y-1">
                @foreach ($payload['notas'] as $nota)
                    <li>{{ is_scalar($nota) ? $nota : json_encode($nota, JSON_UNESCAPED_UNICODE) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <details class="card">
        <summary class="cursor-pointer text-sm font-semibold text-slate-700">Ver payload JSON completo</summary>
        <pre class="mt-3 overflow-x-auto rounded bg-slate-50 p-3 text-xs text-slate-800">{{ json_encode($payload, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
    </details>
@endsection
