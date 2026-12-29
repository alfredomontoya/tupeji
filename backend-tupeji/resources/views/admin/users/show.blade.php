@extends('admin.layout')

@section('title', 'Usuario: '.$user->username)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('web.usuarios.index') }}" class="link-action inline-flex items-center gap-1">
                @include('admin.partials.icon', ['name' => 'back'])
                Volver a usuarios
            </a>
            <h1 class="page-title mt-2">{{ trim(($user->grado ?? '').' '.($user->nombres ?? '')) ?: $user->username }}</h1>
            <p class="page-subtitle">Usuario <strong>{{ $user->username }}</strong> · ID #{{ $user->id }}</p>
        </div>
        <div class="row-actions">
            <span class="badge badge-{{ $user->estado === 'aprobado' ? 'success' : ($user->estado === 'rechazado' ? 'danger' : 'warning') }}">{{ $user->estado }}</span>
            <a href="{{ route('web.usuarios.edit', $user) }}" class="btn btn-primary">Editar usuario</a>
        </div>
    </div>

    <div class="card-grid card-grid-2 mb-6">
        <div class="card">
            <h2 class="section-title">Datos personales</h2>
            <dl class="data-grid">
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Nombres</dt><dd class="text-sm font-medium">{{ $user->nombres ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Grado</dt><dd class="text-sm font-medium">{{ $user->grado ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Cédula de identidad</dt><dd class="text-sm font-medium">{{ $user->ci ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Fecha de nacimiento</dt><dd class="text-sm font-medium">{{ $user->fecha_nacimiento?->format('d/m/Y') ?? '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Teléfono</dt><dd class="text-sm font-medium">{{ $user->telefono ?: '—' }}</dd></div>
                <div class="data-item"><dt class="text-xs uppercase text-slate-500">Dirección</dt><dd class="text-sm font-medium break-words">{{ $user->direccion ?: '—' }}</dd></div>
            </dl>
        </div>
        <div class="card">
            <h2 class="section-title">Cuenta y acceso</h2>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs uppercase text-slate-500">Usuario</dt><dd class="font-medium">{{ $user->username }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Estado</dt><dd class="font-medium">{{ $user->estado }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Roles</dt><dd class="flex flex-wrap gap-1">
                    @forelse ($user->roleSlugs() as $slug)
                        @include('admin.partials.role-badge', ['slug' => $slug])
                    @empty
                        <span class="text-slate-500">Sin roles asignados</span>
                    @endforelse
                </dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Aprobado</dt><dd class="font-medium">{{ $user->approved_at?->format('d/m/y H:i:s') ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Motivo de rechazo</dt><dd class="font-medium break-words">{{ $user->motivo_rechazo ?: '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Device ID</dt><dd class="font-medium font-mono text-xs break-words">{{ $user->device_id ?: '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Creado / Actualizado</dt><dd class="text-xs text-slate-600">{{ $user->created_at?->format('d/m/y H:i:s') }} · {{ $user->updated_at?->format('d/m/y H:i:s') }}</dd></div>
            </dl>
        </div>
    </div>

    <div class="card table-card">
        <div class="card-header">
            <h2 class="section-title mb-0">Vínculos de Telegram</h2>
        </div>
        <table class="responsive-table w-full text-left text-sm">
            <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">Telegram ID</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Vinculado</th>
                    <th class="px-4 py-3">Revocado</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($user->telegramLinks->sortByDesc('linked_at') as $link)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-mono text-xs" data-label="Telegram ID">{{ $link->telegram_user_id }}</td>
                        <td class="px-4 py-3" data-label="Estado">
                            <span class="badge badge-{{ $link->status === 'active' ? 'success' : 'warning' }}">{{ $link->status }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs" data-label="Vinculado">{{ $link->linked_at?->format('d/m/y H:i:s') ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs" data-label="Revocado">{{ $link->revoked_at?->format('d/m/y H:i:s') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Sin vínculos de Telegram registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
