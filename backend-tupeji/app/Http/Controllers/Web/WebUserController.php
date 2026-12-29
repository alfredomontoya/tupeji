<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\TelegramLink;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class WebUserController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $perPage = $this->resolvePerPage($request);
        $users = User::query()
            ->with(['roles', 'telegramLinks'])
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($inner) use ($q): void {
                    $inner->where('nombres', 'like', "%{$q}%")
                        ->orWhere('grado', 'like', "%{$q}%")
                        ->orWhere('ci', 'like', "%{$q}%")
                        ->orWhere('username', 'like', "%{$q}%")
                        ->orWhere('telefono', 'like', "%{$q}%");
                });
            })
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        $data = [
            'users' => $users,
            'q' => $q,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions(),
        ];

        if ($request->ajax()) {
            return view('admin.partials.lists.usuarios', $data);
        }

        return view('admin.users.index', $data + [
            'roles' => Role::query()->orderBy('id')->get(),
        ]);
    }

    public function show(User $user): View
    {
        $user->load(['roles', 'telegramLinks']);

        return view('admin.users.show', ['user' => $user]);
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => new User,
            'roles' => Role::query()->orderBy('id')->get(),
            'selectedRoles' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateUser($request, null);
        $roles = $this->validateRoles($request);

        try {
            DB::transaction(function () use ($data, $roles): void {
                $user = User::query()->create($data);
                $user->roles()->sync($this->roleIdsFor($roles));
            });
        } catch (Throwable $exception) {
            return back()->withErrors(['guardar' => 'No se pudo crear el usuario: '.$exception->getMessage()])->withInput();
        }

        return redirect()->route('web.usuarios.index')->with('status', 'Usuario creado correctamente.');
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user->load('roles'),
            'roles' => Role::query()->orderBy('id')->get(),
            'selectedRoles' => $user->roleSlugs(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validateUser($request, $user);
        $roles = $this->validateRoles($request);

        if ($user->isAdmin() && ! in_array('admin', $roles, true)) {
            $otherAdmins = User::query()
                ->whereKeyNot($user->id)
                ->whereHas('roles', fn ($q) => $q->where('slug', 'admin'))
                ->exists();

            if (! $otherAdmins) {
                return back()->withErrors(['roles' => 'Debe existir al menos un usuario administrador.'])->withInput();
            }
        }

        try {
            DB::transaction(function () use ($user, $data, $roles): void {
                $user->update($data);
                $user->roles()->sync($this->roleIdsFor($roles));

                if ($data['estado'] !== 'aprobado') {
                    TelegramLink::query()
                        ->where('user_id', $user->id)
                        ->where('status', 'active')
                        ->update(['status' => 'revoked']);
                }
            });
        } catch (Throwable $exception) {
            return back()->withErrors(['guardar' => 'No se pudo actualizar el usuario: '.$exception->getMessage()])->withInput();
        }

        return redirect()->route('web.usuarios.index')->with('status', 'Usuario actualizado correctamente.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->isAdmin()) {
            $otherAdmins = User::query()
                ->whereKeyNot($user->id)
                ->whereHas('roles', fn ($q) => $q->where('slug', 'admin'))
                ->exists();

            if (! $otherAdmins) {
                return back()->withErrors(['baja' => 'No se puede dar de baja al último administrador.']);
            }
        }

        DB::transaction(function () use ($user): void {
            $user->update(['estado' => 'rechazado']);
            TelegramLink::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->update(['status' => 'revoked']);
        });

        return redirect()->route('web.usuarios.index')->with('status', 'Usuario dado de baja; su bitácora se conserva.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUser(Request $request, ?User $user): array
    {
        $rules = [
            'nombres' => ['required', 'string', 'max:255'],
            'grado' => ['nullable', 'string', 'max:50'],
            'ci' => ['required', 'string', 'max:50', Rule::unique('users', 'ci')->ignore($user?->id)],
            'fecha_nacimiento' => ['nullable', 'date_format:Y-m-d'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'username' => ['required', 'string', 'max:80', 'alpha_num', Rule::unique('users', 'username')->ignore($user?->id)],
            'password' => [$user === null ? 'required' : 'nullable', 'string', 'min:6', 'max:255'],
            'estado' => ['required', 'in:pendiente,aprobado,rechazado'],
        ];

        $data = $request->validate($rules, [
            'required' => 'El campo :attribute es obligatorio.',
            'unique' => 'El :attribute ya está registrado.',
            'alpha_num' => 'El :attribute solo puede contener letras y números.',
            'min' => 'El :attribute debe tener al menos :min caracteres.',
        ], [
            'nombres' => 'nombres',
            'grado' => 'grado',
            'ci' => 'cédula de identidad',
            'fecha_nacimiento' => 'fecha de nacimiento',
            'direccion' => 'dirección',
            'telefono' => 'teléfono',
            'username' => 'usuario',
            'password' => 'contraseña',
            'estado' => 'estado',
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        if ($user === null) {
            $data['approved_at'] = $data['estado'] === 'aprobado' ? now() : null;
        } elseif ($user->estado !== 'aprobado' && $data['estado'] === 'aprobado') {
            $data['approved_at'] = now();
        }

        return $data;
    }

    /** @param list<string> $slugs
     * @return list<int>
     */
    private function roleIdsFor(array $slugs): array
    {
        return Role::query()->whereIn('slug', $slugs)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<string> */
    private function validateRoles(Request $request): array
    {
        $validated = $request->validate([
            'roles' => ['array'],
            'roles.*' => ['string', Rule::in(['admin', 'bsisa', 'ruat', 'diprove', 'deuda'])],
        ]);

        return array_values(array_unique($validated['roles'] ?? []));
    }
}
