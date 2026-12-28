<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppCredential;
use App\Models\BotSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BotConfigController extends Controller
{
    /**
     * Entrega el BOT_TOKEN cifrado en BD exclusivamente al bot autenticado con X-Bot-Secret.
     * Si no hay token en BD, devuelve null y el bot usa su respaldo local de .env.
     */
    public function token(): JsonResponse
    {
        $setting = BotSetting::query()->where('key', 'bot_token')->first();
        $token = $setting?->value;

        return response()->json([
            'status' => 'ok',
            'bot_token' => $token !== null && $token !== '' ? $token : null,
            'source' => $token ? 'database' : 'env',
            'bot_username' => BotSetting::getValue('bot_username'),
            'updated_at' => $setting?->updated_at?->toISOString(),
        ]);
    }

    /** Estado en vivo del bot para mostrarlo en el panel admin. */
    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['nullable', 'string', 'max:64'],
            'token_source' => ['nullable', 'string', 'in:database,env,cache'],
            'mode' => ['nullable', 'string', 'max:20'],
            'public_mode' => ['nullable', 'string', 'in:offline_first'],
            'log_enabled' => ['nullable', 'boolean'],
        ]);

        BotSetting::setValue('bot_runtime', json_encode([
            'username' => $validated['username'] ?? null,
            'token_source' => $validated['token_source'] ?? 'env',
            'mode' => $validated['mode'] ?? 'polling',
            'public_mode' => $validated['public_mode'] ?? 'offline_first',
            'log_enabled' => (bool) ($validated['log_enabled'] ?? true),
            'last_seen_at' => now()->toISOString(),
        ], JSON_UNESCAPED_SLASHES));

        return response()->json(['status' => 'ok']);
    }

    public function credentials(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'app' => ['required', 'string', 'in:RUAT,BSISA,DIPROVE'],
        ]);

        $app = strtoupper((string) $validated['app']);
        $credential = AppCredential::query()->where('app', $app)->first();

        return response()->json([
            'status' => 'ok',
            'app' => $app,
            'configured' => $credential !== null && $credential->username !== null && $credential->password !== null,
            'username' => $credential?->username,
            'password' => $credential?->password,
            'updated_at' => $credential?->updated_at?->toISOString(),
        ]);
    }
}
