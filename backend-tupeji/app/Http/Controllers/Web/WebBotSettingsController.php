<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BotSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

class WebBotSettingsController extends Controller
{
    private const KEY_TOKEN = 'bot_token';

    private const KEY_USERNAME = 'bot_username';

    private const KEY_RUNTIME = 'bot_runtime';

    public function index(): View
    {
        $token = BotSetting::getValue(self::KEY_TOKEN);
        $runtimeRaw = BotSetting::getValue(self::KEY_RUNTIME);
        $runtime = $runtimeRaw !== null ? json_decode($runtimeRaw, true) : null;

        return view('admin.bot.index', [
            'configured' => $token !== null && $token !== '',
            'masked' => $token !== null && $token !== ''
                ? '••••••••'.substr($token, -4)
                : null,
            'botUsername' => BotSetting::getValue(self::KEY_USERNAME),
            'updatedAt' => BotSetting::query()->where('key', self::KEY_TOKEN)->first()?->updated_at,
            'runtime' => is_array($runtime) ? $runtime : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bot_token' => ['required', 'string', 'regex:/^\d{6,12}:[A-Za-z0-9_-]{30,}$/'],
        ], [
            'bot_token.regex' => 'El token debe tener el formato <id>:<clave> entregado por @BotFather.',
        ]);

        $token = trim((string) $validated['bot_token']);
        $username = null;
        $telegramError = null;
        $verified = false;

        try {
            $response = Http::timeout(6)->acceptJson()->get("https://api.telegram.org/bot{$token}/getMe");
            $body = $response->json();
            if ($response->successful() && is_array($body) && ($body['ok'] ?? false) === true) {
                $username = is_string($body['result']['username'] ?? null) ? $body['result']['username'] : null;
                $verified = true;
            } else {
                $telegramError = is_string($body['description'] ?? null) ? $body['description'] : 'respuesta inválida de Telegram';
            }
        } catch (Throwable $e) {
            $telegramError = 'No se pudo contactar a Telegram ('.$e->getMessage().')';
        }

        if (! $verified && $telegramError !== null && str_contains($telegramError, 'Unauthorized')) {
            return redirect()->route('web.bot.index')
                ->withErrors(['bot_token' => 'Telegram rechazó el token: '.$telegramError])
                ->withInput();
        }

        $previous = BotSetting::getValue(self::KEY_TOKEN);
        BotSetting::setValue(self::KEY_TOKEN, $token, Auth::id());
        BotSetting::setValue(self::KEY_USERNAME, $username, Auth::id());

        $message = $username !== null
            ? "Token de @{$username} guardado cifrado en BD. El bot lo adoptará automáticamente en menos de 15 segundos."
            : 'Token guardado cifrado en BD (sin verificación de Telegram; '.($telegramError ?? 'sin respuesta').').';

        if ($previous !== null && $previous !== $token) {
            $message .= ' Se reemplazó el token anterior.';
        }

        return redirect()->route('web.bot.index')->with('status', $message);
    }

    public function destroy(): RedirectResponse
    {
        foreach ([self::KEY_TOKEN, self::KEY_USERNAME] as $key) {
            BotSetting::query()->where('key', $key)->delete();
        }

        return redirect()->route('web.bot.index')
            ->with('status', 'Token de BD eliminado. El bot volverá a usar BOT_TOKEN del archivo .env (si está definido).');
    }
}
