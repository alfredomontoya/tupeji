@extends('admin.layout')

@section('title', 'Registro de bitácora #'.$log->id)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('web.bitacora.index') }}" class="link-action inline-flex items-center gap-1">
                @include('admin.partials.icon', ['name' => 'back'])
                Volver a bitácora
            </a>
            <h1 class="page-title mt-2">Registro #{{ $log->id }}</h1>
            <p class="page-subtitle">Consulta de <strong>{{ $log->aplicacion }}</strong> · {{ $log->fecha_hora?->format('d/m/y H:i:s') ?? '—' }}</p>
        </div>
        <span class="badge badge-{{ match($log->estatus) { 'ok' => 'success', 'empty' => 'warning', 'error' => 'danger', default => 'neutral' } }}">{{ $log->estatus }}</span>
    </div>

    <div class="card-grid card-grid-2">
        <div class="card">
            <h2 class="section-title">Detalle de la consulta</h2>
            <dl class="data-grid">
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Aplicación</dt><dd class="text-sm font-medium">{{ $log->aplicacion ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Comando</dt><dd class="text-sm font-medium font-mono">{{ $log->comando ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Dato consultado</dt><dd class="text-sm font-medium font-mono break-words">{{ $log->dato_consultado ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Estatus</dt><dd class="text-sm font-medium">{{ $log->estatus ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Fecha y hora</dt><dd class="text-sm font-medium">{{ $log->fecha_hora?->format('d/m/y H:i:s') ?? '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Registrado</dt><dd class="text-sm font-medium">{{ $log->created_at?->format('d/m/y H:i:s') ?? '—' }}</dd></div>
            </dl>
        </div>
        <div class="card">
            <h2 class="section-title">Usuario y Telegram</h2>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs uppercase text-slate-500">Usuario</dt><dd class="font-medium">{{ $log->username ?? $log->user?->username ?? 'público' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Telegram ID</dt><dd class="font-medium font-mono">{{ $log->telegram_user_id ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Usuario vinculado en BD</dt><dd class="font-medium">
                    @if ($log->user)
                        <a href="{{ route('web.usuarios.show', $log->user) }}" class="link-action">{{ $log->user->username }}</a>
                    @else
                        Sin vínculo (consulta pública)
                    @endif
                </dd></div>
                <div><dt class="text-xs uppercase text-slate-500">ID de usuario interno</dt><dd class="font-medium">{{ $log->user_id ?? '—' }}</dd></div>
            </dl>
        </div>
    </div>
@endsection
