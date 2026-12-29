@if ($error)
    <div class="alert alert-error" role="alert">{{ $error }}</div>
@endif

@if ($desde)
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-label">Total</div>
            <div class="stat-value">{{ $resumen['total'] }}</div>
        </div>
        <div class="stat-card stat-success">
            <div class="stat-label">OK</div>
            <div class="stat-value">{{ $resumen['ok'] }}</div>
        </div>
        <div class="stat-card stat-warning">
            <div class="stat-label">Sin resultado</div>
            <div class="stat-value">{{ $resumen['empty'] }}</div>
        </div>
        <div class="stat-card stat-danger">
            <div class="stat-label">Error</div>
            <div class="stat-value">{{ $resumen['error'] }}</div>
        </div>
    </div>

    <p class="page-subtitle mb-3">
        Usuario <strong>{{ $usuario }}</strong> · {{ $desde->format('d/m/y H:i:s') }} a {{ $hasta?->format('d/m/y H:i:s') }}
        @if ($logs) · página {{ $logs->currentPage() }} de {{ max(1, $logs->lastPage()) }} @endif
    </p>
@endif

<div class="card table-card">
    <table class="responsive-table w-full text-left text-sm">
        <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
            <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">Usuario</th>
                <th class="px-4 py-3">Aplicación</th>
                <th class="px-4 py-3">Dato consultado</th>
                <th class="px-4 py-3">Comando</th>
                <th class="px-4 py-3">Estatus</th>
                <th class="px-4 py-3">Fecha y hora</th>
                <th class="px-4 py-3">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            @forelse (($logs ?? collect()) as $log)
                @php
                    $badge = match($log->estatus) {
                        'ok' => 'badge-success',
                        'empty' => 'badge-warning',
                        'error' => 'badge-danger',
                        default => 'badge-neutral',
                    };
                @endphp
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 text-slate-500" data-label="ID">{{ $log->id }}</td>
                    <td class="px-4 py-3 font-medium" data-label="Usuario">{{ $log->username ?? $log->user?->username ?? '—' }}</td>
                    <td class="px-4 py-3" data-label="Aplicación"><span class="badge badge-neutral">{{ $log->aplicacion }}</span></td>
                    <td class="px-4 py-3 font-mono text-xs" data-label="Dato consultado">{{ $log->dato_consultado }}</td>
                    <td class="px-4 py-3 text-slate-600" data-label="Comando">{{ $log->comando }}</td>
                    <td class="px-4 py-3" data-label="Estatus"><span class="badge {{ $badge }}">{{ $log->estatus }}</span></td>
                    <td class="px-4 py-3 text-slate-600" data-label="Fecha y hora">{{ $log->fecha_hora?->format('d/m/y H:i:s') }}</td>
                    <td class="px-4 py-3" data-label="Acciones">
                        <div class="row-actions">
                            <a href="{{ route('web.bitacora.show', $log) }}" class="icon-btn" title="Ver detalle" aria-label="Ver detalle del registro #{{ $log->id }}">
                                @include('admin.partials.icon', ['name' => 'view'])
                            </a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-6 text-center text-slate-500">Sin registros para el filtro seleccionado.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($logs)
    <div class="mt-4">{{ $logs->links('admin.partials.pagination') }}</div>
@endif
