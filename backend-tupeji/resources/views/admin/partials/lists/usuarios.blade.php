<div class="card table-card">
    <table class="responsive-table w-full text-left text-sm">
        <thead class="border-b bg-slate-50 text-xs uppercase text-slate-600">
            <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">Usuario</th>
                <th class="px-4 py-3">Grado / Nombres</th>
                <th class="px-4 py-3">CI</th>
                <th class="px-4 py-3">Roles</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            @forelse ($users as $user)
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 text-slate-500" data-label="ID">{{ $user->id }}</td>
                    <td class="px-4 py-3 font-medium" data-label="Usuario">{{ $user->username }}</td>
                    <td class="px-4 py-3" data-label="Grado / Nombres">{{ trim(($user->grado ?? '').' '.($user->nombres ?? '')) }}</td>
                    <td class="px-4 py-3" data-label="CI">{{ $user->ci }}</td>
                    <td class="px-4 py-3" data-label="Roles">
                        <div class="flex flex-wrap gap-1">
                            @foreach ($user->roleSlugs() as $slug)
                                @include('admin.partials.role-badge', ['slug' => $slug])
                            @endforeach
                        </div>
                    </td>
                    <td class="px-4 py-3" data-label="Estado">
                        <span class="badge badge-{{ $user->estado === 'aprobado' ? 'success' : ($user->estado === 'rechazado' ? 'danger' : 'warning') }}">{{ $user->estado }}</span>
                    </td>
                    <td class="px-4 py-3" data-label="Acciones">
                        <div class="row-actions">
                            <a href="{{ route('web.usuarios.show', $user) }}" class="icon-btn" title="Ver detalle" aria-label="Ver detalle de {{ $user->username }}">
                                @include('admin.partials.icon', ['name' => 'view'])
                            </a>
                            <a href="{{ route('web.usuarios.edit', $user) }}" class="icon-btn" title="Editar" aria-label="Editar a {{ $user->username }}">
                                @include('admin.partials.icon', ['name' => 'edit'])
                            </a>
                            <form method="POST" action="{{ route('web.usuarios.destroy', $user) }}" onsubmit="return confirm('¿Dar de baja a {{ $user->username }}? Se revocará su vínculo de Telegram y conservará su bitácora.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="icon-btn icon-btn-danger" title="Dar de baja" aria-label="Dar de baja a {{ $user->username }}">
                                    @include('admin.partials.icon', ['name' => 'delete'])
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">No hay usuarios.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $users->links('admin.partials.pagination') }}</div>
