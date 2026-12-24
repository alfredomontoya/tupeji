@extends('admin.layout')

@section('title', 'Usuarios y roles')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Usuarios y roles</h1>
            <p class="text-sm text-slate-600">Roles: admin (acceso total), bsisa, ruat, diprove. Un usuario puede tener varios roles.</p>
        </div>
        <a href="{{ route('web.usuarios.create') }}" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">+ Nuevo usuario</a>
    </div>

    <form method="GET" action="{{ route('web.usuarios.index') }}" class="mb-4 flex gap-2">
        <input type="text" name="q" value="{{ $q }}" placeholder="Buscar por nombre, grado, CI, usuario o teléfono"
            class="w-full max-w-md rounded border border-slate-300 px-3 py-2 text-sm">
        <button type="submit" class="rounded bg-slate-700 px-4 py-2 text-sm text-white hover:bg-slate-600">Buscar</button>
        @if ($q !== '')
            <a href="{{ route('web.usuarios.index') }}" class="rounded border border-slate-300 px-3 py-2 text-sm">Limpiar</a>
        @endif
    </form>

    <div class="overflow-x-auto rounded-lg bg-white shadow">
        <table class="w-full text-left text-sm">
            <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">ID</th>
                    <th class="px-4 py-3">Usuario</th>
                    <th class="px-4 py-3">Grado / Nombres</th>
                    <th class="px-4 py-3">CI</th>
                    <th class="px-4 py-3">Teléfono</th>
                    <th class="px-4 py-3">Dirección</th>
                    <th class="px-4 py-3">Roles</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Telegram</th>
                    <th class="px-4 py-3">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($users as $user)
                    @php
                        $slugs = $user->roleSlugs();
                        $activeLink = $user->telegramLinks->firstWhere('status', 'active');
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-slate-500">{{ $user->id }}</td>
                        <td class="px-4 py-3 font-medium">{{ $user->username }}</td>
                        <td class="px-4 py-3">{{ trim(($user->grado ?? '').' '.($user->nombres ?? '')) }}</td>
                        <td class="px-4 py-3">{{ $user->ci }}</td>
                        <td class="px-4 py-3">{{ $user->telefono }}</td>
                        <td class="px-4 py-3">{{ $user->direccion }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @foreach ($slugs as $slug)
                                    <span class="rounded bg-slate-900 px-2 py-0.5 text-xs text-white">{{ $slug }}</span>
                                @endforeach
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ $user->estado }}</td>
                        <td class="px-4 py-3 text-xs">
                            @if ($activeLink)
                                Activo ({{ $activeLink->telegram_user_id }})
                            @else
                                Sin vínculo
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('web.usuarios.edit', $user) }}" class="text-slate-900 underline">Editar</a>
                                <form method="POST" action="{{ route('web.usuarios.destroy', $user) }}" onsubmit="return confirm('¿Dar de baja a {{ $user->username }}? Se revocará su vínculo de Telegram y conservará su bitácora.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">Baja</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-4 py-6 text-center text-slate-500">No hay usuarios.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $users->links() }}</div>
@endsection
