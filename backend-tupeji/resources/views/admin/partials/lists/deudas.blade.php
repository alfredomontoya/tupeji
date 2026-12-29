<div class="card table-card">
    <table class="responsive-table w-full text-left text-sm">
        <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
            <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">Identificador</th>
                <th class="px-4 py-3">Criterio</th>
                <th class="px-4 py-3">Placa / Póliza</th>
                <th class="px-4 py-3">Total</th>
                <th class="px-4 py-3">Resultado</th>
                <th class="px-4 py-3">Consultado por</th>
                <th class="px-4 py-3">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            @forelse ($snapshots as $row)
                @php
                    $p = is_array($row->payload) ? $row->payload : (json_decode((string) $row->payload, true) ?: []);
                    $veh = is_array($p['vehiculo'] ?? null) ? $p['vehiculo'] : [];
                    $criterio = $p['criterio'] ?? '—';
                    $placa = $veh['Placa PTA'] ?? $veh['placa'] ?? $veh['PLACA PTA'] ?? '—';
                    $poliza = $veh['Póliza'] ?? $veh['poliza'] ?? $veh['POLIZA'] ?? '—';
                    $total = $p['total'] ?? null;
                    $usuario = $row->user?->username ?? 'público';
                @endphp
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 text-slate-500" data-label="ID">{{ $row->id }}</td>
                    <td class="px-4 py-3 font-semibold font-mono text-xs" data-label="Identificador">{{ $row->identificador }}</td>
                    <td class="px-4 py-3" data-label="Criterio"><span class="badge badge-neutral">{{ $criterio }}</span></td>
                    <td class="px-4 py-3 text-xs" data-label="Placa / Póliza">
                        <div><span class="text-slate-500">Placa:</span> {{ $placa }}</div>
                        <div><span class="text-slate-500">Póliza:</span> {{ $poliza }}</div>
                    </td>
                    <td class="px-4 py-3 font-medium" data-label="Total">{{ $total !== null && $total !== '' ? 'Bs. '.$total : '—' }}</td>
                    <td class="px-4 py-3" data-label="Resultado"><span class="badge badge-success">{{ $row->result }}</span></td>
                    <td class="px-4 py-3 text-xs" data-label="Consultado por">
                        <div class="font-medium text-slate-900">{{ $usuario }}</div>
                        <div class="text-slate-500">{{ ($row->fetched_at ?? $row->created_at)?->format('d/m/y H:i:s') }}</div>
                    </td>
                    <td class="px-4 py-3" data-label="Acciones">
                        <div class="row-actions">
                            <a href="{{ route('web.deudas.show', $row) }}" class="icon-btn" title="Ver detalle" aria-label="Ver detalle de la consulta #{{ $row->id }}">
                                @include('admin.partials.icon', ['name' => 'view'])
                            </a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No hay consultas de deuda guardadas.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $snapshots->links('admin.partials.pagination') }}</div>
