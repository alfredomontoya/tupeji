@extends('admin.layout')

@section('title', 'Vehículo: '.$vehicle->placa)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('web.vehiculos.index') }}" class="link-action inline-flex items-center gap-1">
                @include('admin.partials.icon', ['name' => 'back'])
                Volver a vehículos
            </a>
            <h1 class="page-title mt-2">{{ $vehicle->placa ?: 'Vehículo #'.$vehicle->id }}</h1>
            <p class="page-subtitle">Póliza <strong>{{ $vehicle->nro_poliza ?: '—' }}</strong> · ID #{{ $vehicle->id }}</p>
        </div>
        <div class="stat-pill">
            <span class="stat-label">Estado póliza</span>
            <span class="badge badge-{{ str_contains(mb_strtolower((string) $vehicle->estado_poliza), 'vig') ? 'success' : (str_contains(mb_strtolower((string) $vehicle->estado_poliza), 'venc') ? 'danger' : 'neutral') }}">{{ $vehicle->estado_poliza ?: '—' }}</span>
        </div>
    </div>

    <div class="card-grid card-grid-2 mb-6">
        <div class="card">
            <h2 class="section-title">Identificación y póliza</h2>
            <dl class="data-grid">
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Placa</dt><dd class="text-sm font-semibold">{{ $vehicle->placa ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Nro. de póliza</dt><dd class="text-sm font-medium font-mono">{{ $vehicle->nro_poliza ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Estado póliza</dt><dd class="text-sm font-medium">{{ $vehicle->estado_poliza ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Aseguradora</dt><dd class="text-sm font-medium">{{ $vehicle->aseguradora ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Vencimiento</dt><dd class="text-sm font-medium">{{ $vehicle->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Radicatoria</dt><dd class="text-sm font-medium">{{ $vehicle->radicatoria ?: '—' }}</dd></div>
            </dl>
        </div>
        <div class="card">
            <h2 class="section-title">Propietario</h2>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs uppercase text-slate-500">Nombre</dt><dd class="font-medium">{{ $vehicle->propietario_nombre ?: '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Cédula de identidad</dt><dd class="font-medium">{{ $vehicle->propietario_ci ?: '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Clase / Servicio</dt><dd class="font-medium">{{ trim(($vehicle->clase ?? '').($vehicle->servicio ? ' · '.$vehicle->servicio : '')) ?: '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Actualizado</dt><dd class="text-xs text-slate-600">{{ $vehicle->updated_at?->format('d/m/y H:i:s') ?? '—' }}</dd></div>
            </dl>
        </div>
    </div>

    <div class="card mb-6">
        <h2 class="section-title">Características del vehículo</h2>
        <dl class="data-grid">
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Marca</dt><dd class="text-sm font-medium">{{ $vehicle->marca ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Modelo</dt><dd class="text-sm font-medium">{{ $vehicle->modelo ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Año</dt><dd class="text-sm font-medium">{{ $vehicle->anio ?? '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Tipo</dt><dd class="text-sm font-medium">{{ $vehicle->tipo ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Color</dt><dd class="text-sm font-medium">{{ $vehicle->color ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Combustible</dt><dd class="text-sm font-medium">{{ $vehicle->combustible ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Cilindrada</dt><dd class="text-sm font-medium">{{ $vehicle->cilindrada ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Potencia</dt><dd class="text-sm font-medium">{{ $vehicle->potencia ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Tracción</dt><dd class="text-sm font-medium">{{ $vehicle->traccion ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Nro. de puertas</dt><dd class="text-sm font-medium">{{ $vehicle->numero_puertas ?? '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Capacidad carga (TN)</dt><dd class="text-sm font-medium">{{ $vehicle->capacidad_carga_tn ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Capacidad arrastre (TN)</dt><dd class="text-sm font-medium">{{ $vehicle->capacidad_arrastre_tn ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Procedencia / País</dt><dd class="text-sm font-medium">{{ trim(($vehicle->procedencia ?? '').($vehicle->pais ? ' · '.$vehicle->pais : '')) ?: '—' }}</dd></div>
        </dl>
    </div>

    <div class="card">
        <h2 class="section-title">Identificadores y observaciones</h2>
        <dl class="data-grid">
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Nro. de motor</dt><dd class="text-sm font-medium font-mono break-words">{{ $vehicle->numero_motor ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Nro. de chasis</dt><dd class="text-sm font-medium font-mono break-words">{{ $vehicle->numero_chasis ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Observaciones</dt><dd class="text-sm font-medium break-words">{{ $vehicle->observaciones ?: '—' }}</dd></div>
            <div class="data-item"><dt class="text-xs uppercase text-slate-500">Registrado</dt><dd class="text-sm font-medium">{{ $vehicle->created_at?->format('d/m/y H:i:s') ?? '—' }}</dd></div>
        </dl>
    </div>
@endsection
