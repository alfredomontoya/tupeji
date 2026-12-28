@extends('admin.layout')

@section('title', 'Consultas de deuda')

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Consultas de deuda (RUAT)</h1>
            <p class="text-sm text-slate-600">Snapshots guardados en <code>bot_source_snapshots</code> (source=<strong>deuda</strong>). El JSON completo queda en <code>payload</code>.</p>
        </div>
        <div class="rounded-lg bg-white px-4 py-2 shadow">
            <span class="text-xs uppercase text-slate-500">Total</span>
            <span class="ml-2 text-lg font-semibold">{{ number_format($total) }}</span>
        </div>
    </div>

    <form method="GET" action="{{ route('web.deudas.index') }}" class="mb-4 grid grid-cols-1 gap-3 rounded-lg bg-white p-4 shadow sm:grid-cols-4">
        <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-medium">Buscar</label>
            <input name="q" type="text" value="{{ $q }}" placeholder="Identificador (placa/póliza/COPO) o ID" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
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
                <a href="{{ route('web.deudas.index') }}" class="rounded border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="overflow-x-auto rounded-lg bg-white shadow">
        <table class="w-full min-w-[980px] text-left text-sm">
            <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">ID</th>
                    <th class="px-4 py-3">Identificador</th>
                    <th class="px-4 py-3">Criterio</th>
                    <th class="px-4 py-3">Placa / Póliza</th>
                    <th class="px-4 py-3">Total</th>
                    <th class="px-4 py-3">Resultado</th>
                    <th class="px-4 py-3">Consultado por</th>
                    <th class="px-4 py-3">Acción</th>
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
                        <td class="px-4 py-3 text-slate-500">{{ $row->id }}</td>
                        <td class="px-4 py-3 font-semibold font-mono text-xs">{{ $row->identificador }}</td>
                        <td class="px-4 py-3"><span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium">{{ $criterio }}</span></td>
                        <td class="px-4 py-3 text-xs">
                            <div><span class="text-slate-500">Placa:</span> {{ $placa }}</div>
                            <div><span class="text-slate-500">Póliza:</span> {{ $poliza }}</div>
                        </td>
                        <td class="px-4 py-3 font-medium">{{ $total !== null && $total !== '' ? 'Bs. '.$total : '—' }}</td>
                        <td class="px-4 py-3"><span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-900">{{ $row->result }}</span></td>
                        <td class="px-4 py-3 text-xs">
                            <div class="font-medium text-slate-900">{{ $usuario }}</div>
                            <div class="text-slate-500">{{ ($row->fetched_at ?? $row->created_at)?->format('d/m/y H:i:s') }}</div>
                        </td>
                        <td class="px-4 py-3"><a href="{{ route('web.deudas.show', $row) }}" class="text-slate-900 underline">Ver</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No hay consultas de deuda guardadas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $snapshots->links('admin.partials.pagination') }}</div>
@endsection
