<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AppCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WebAppCredentialController extends Controller
{
    /** @var array<string, string> */
    public const APPS = [
        'RUAT' => 'RUAT',
        'BSISA' => 'BSISA',
        'DIPROVE' => 'DIPROVE',
    ];

    public function index(): View
    {
        $credentials = AppCredential::query()->get()->keyBy('app');

        return view('admin.apps.index', [
            'apps' => self::APPS,
            'credentials' => $credentials,
        ]);
    }

    public function store(Request $request, string $app): RedirectResponse
    {
        $app = strtoupper($app);

        if (! array_key_exists($app, self::APPS)) {
            abort(404);
        }

        $validated = $request->validate([
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        $existing = AppCredential::query()->where('app', $app)->first();
        $password = ($validated['password'] ?? '') !== '' ? $validated['password'] : $existing?->password;

        AppCredential::query()->updateOrCreate(
            ['app' => $app],
            [
                'username' => ($validated['username'] ?? '') !== '' ? $validated['username'] : null,
                'password' => $password ?: null,
                'updated_by' => Auth::id(),
            ],
        );

        return redirect()->route('web.aplicaciones.index')->with('status', "Credenciales de {$app} guardadas. El bot reautenticará esta aplicación.");
    }

    public function destroy(string $app): RedirectResponse
    {
        $app = strtoupper($app);

        if (! array_key_exists($app, self::APPS)) {
            abort(404);
        }

        AppCredential::query()->where('app', $app)->delete();

        return redirect()->route('web.aplicaciones.index')->with('status', "Credenciales de {$app} eliminadas; el bot usará el respaldo del archivo .env.");
    }
}
