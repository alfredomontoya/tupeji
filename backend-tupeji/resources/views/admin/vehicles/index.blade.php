@extends('admin.layout')

@section('title', 'Vehículos')

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Vehículos guardados</h1>
            <p class="text-sm text-slate-600">Datos de vehículos almacenados en el backend (snapshot RUAT / sincronizaciones).</p>
        </div>
        <div class="rounded-lg bg-white px-4 py-2 shadow">
            <span class="text-xs uppercase text-slate-500">Total</span>
            <span class="ml-2 text-lg font-semibold">{{ number_format($total) }}</span>
        </div>
    </div>

    <form method="GET" action="{{ route('web.vehiculos.index') }}" class="mb-4 grid grid-cols-1 gap-3 rounded-lg bg-white p-4 shadow sm:grid-cols-4">
        <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-medium">Buscar</label>
            <input name="q" type="text" value="{{ $q }}" placeholder="Placa, póliza, CI, propietario, marca, chasis..." class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium">Por página</label>
            <select name="per_page" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                @foreach ([15, 25, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Buscar</button>
            @if ($q !== '')
                <a href="{{ route('web.vehiculos.index') }}" class="rounded border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="overflow-x-auto rounded-lg bg-white shadow">
        <table class="w-full min-w-[1100px] text-left text-sm">
            <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">Placa</th>
                    <th class="px-4 py-3">Póliza</th>
                    <th class="px-4 py-3">Propietario</th>
                    <th class="px-4 py-3">CI</th>
                    <th class="px-4 py-3">Vehículo</th>
                    <th class="px-4 py-3">Estado póliza</th>
                    <th class="px-4 py-3">Vencimiento</th>
                    <th class="px-4 py-3">Actualizado</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($vehicles as $vehicle)
                    @php
                        $estado = mb_strtolower((string) $vehicle->estado_poliza);
                        $badge = str_contains($estado, 'vig') ? 'bg-emerald-100 text-emerald-900'
                            : (str_contains($estado, 'venc') ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700');
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-semibold">{{ $vehicle->placa }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $vehicle->nro_poliza }}</td>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $vehicle->propietario_nombre ?: '—' }}</div>
                            <div class="text-xs text-slate-500">{{ trim(($vehicle->clase ? $vehicle->clase.' · ' : '').($vehicle->servicio ?? '')) }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $vehicle->propietario_ci ?: '—' }}</td>
                        <td class="px-4 py-3">
                            <div>{{ trim(($vehicle->marca ?? '').' '.($vehicle->modelo ?? '').' '.($vehicle->anio ? '('.$vehicle->anio.')' : '')) ?: '—' }}</div>
                            <div class="text-xs text-slate-500">{{ trim(($vehicle->tipo ?? '').($vehicle->color ? ' · '.$vehicle->color : '')) }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded px-2 py-0.5 text-xs font-medium {{ $badge }}">{{ $vehicle->estado_poliza ?: '—' }}</span>
                        </td>
                        <td class="px-4 py-3">{{ $vehicle->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-slate-500">{{ $vehicle->updated_at?->format('d/m/y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No hay vehículos guardados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $vehicles->links('admin.partials.pagination') }}</div>
@endsection
