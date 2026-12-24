<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConsultationLog;
use App\Models\TelegramLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BotPublicDeudaLogController extends Controller
{
    /**
     * Registra en la bitácora una consulta pública de deuda sin exigir vínculo ni rol.
     * Solo escritura: el bot nunca lee datos desde la base de datos del backend.
     */
    public function registrar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'username' => ['nullable', 'string', 'max:80'],
            'identificador' => ['required', 'string', 'max:120'],
            'estatus' => ['required', 'string', 'in:ok,empty,error'],
            'comando' => ['nullable', 'string', 'max:40'],
            'duracion_ms' => ['nullable', 'integer', 'min:0'],
        ]);

        $link = TelegramLink::query()
            ->with('user')
            ->where('telegram_user_id', $validated['telegram_user_id'])
            ->first();
        $activeLink = $link !== null && $link->isActiveForApprovedUser() ? $link : null;

        $username = trim((string) ($validated['username'] ?? ''));
        if ($username === '') {
            $username = $activeLink?->user?->username ?? 'público';
        }
        $username = ltrim($username, '@');

        $log = ConsultationLog::query()->create([
            'user_id' => $activeLink?->user_id,
            'telegram_user_id' => $validated['telegram_user_id'],
            'username' => $username,
            'aplicacion' => 'RUAT',
            'dato_consultado' => strtoupper(trim((string) $validated['identificador'])),
            'comando' => (string) ($validated['comando'] ?? '/deuda'),
            'estatus' => (string) $validated['estatus'],
            'fecha_hora' => now(),
        ]);

        return response()->json([
            'status' => 'ok',
            'log_id' => $log->id,
        ]);
    }
}
