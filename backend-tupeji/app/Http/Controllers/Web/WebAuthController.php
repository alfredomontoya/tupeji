<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WebAuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user !== null && $user->isAdmin()) {
            return redirect()->route('web.usuarios.index');
        }

        if ($user !== null) {
            Auth::logout();
        }

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'username.required' => 'El usuario es obligatorio.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        if (! Auth::attempt(['username' => $credentials['username'], 'password' => $credentials['password']])) {
            return back()->withErrors(['acceso' => 'Usuario o contraseña incorrectos.'])->onlyInput('username');
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->isAdmin() || $user->estado !== 'aprobado') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors(['acceso' => 'Solo los usuarios administradores aprobados pueden ingresar al panel.'])->onlyInput('username');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('web.usuarios.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('web.login');
    }
}
