<div class="card table-card">
    <table class="responsive-table w-full text-left text-sm">
        <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
            <tr>
                <th class="px-4 py-3">Placa</th>
                <th class="px-4 py-3">Póliza</th>
                <th class="px-4 py-3">Propietario</th>
                <th class="px-4 py-3">Estado póliza</th>
                <th class="px-4 py-3">Vencimiento</th>
                <th class="px-4 py-3">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            @forelse ($vehicles as $vehicle)
                @php
                    $estado = mb_strtolower((string) $vehicle->estado_poliza);
                    $badge = str_contains($estado, 'vig') ? 'badge-success'
                        : (str_contains($estado, 'venc') ? 'badge-danger' : 'badge-neutral');
                @endphp
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 font-semibold" data-label="Placa">{{ $vehicle->placa }}</td>
                    <td class="px-4 py-3 font-mono text-xs" data-label="Póliza">{{ $vehicle->nro_poliza }}</td>
                    <td class="px-4 py-3" data-label="Propietario">{{ $vehicle->propietario_nombre ?: '—' }}</td>
                    <td class="px-4 py-3" data-label="Estado póliza">
                        <span class="badge {{ $badge }}">{{ $vehicle->estado_poliza ?: '—' }}</span>
                    </td>
                    <td class="px-4 py-3" data-label="Vencimiento">{{ $vehicle->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</td>
                    <td class="px-4 py-3" data-label="Acciones">
                        <div class="row-actions">
                            <a href="{{ route('web.vehiculos.show', $vehicle) }}" class="icon-btn" title="Ver detalle" aria-label="Ver detalle del vehículo {{ $vehicle->placa }}">
                                @include('admin.partials.icon', ['name' => 'view'])
                            </a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No hay vehículos guardados.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $vehicles->links('admin.partials.pagination') }}</div>
