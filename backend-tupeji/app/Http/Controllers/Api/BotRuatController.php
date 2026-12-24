<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\TelegramLink;
use App\Models\Vehicle;
use App\Services\RuatVehicleSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as Status;

class BotRuatController extends Controller
{
    public function __construct(private readonly RuatVehicleSyncService $syncService) {}

    public function buscar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'tipo' => ['nullable', 'string', 'max:10'],
        ]);

        $link = TelegramLink::query()->with('user')->where('telegram_user_id', $validated['telegram_user_id'])->first();
        if ($link === null || ! $link->isActiveForApprovedUser()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Usuario de Telegram no vinculado o no aprobado',
                'code' => 'not_linked',
            ], Status::HTTP_FORBIDDEN);
        }

        $link->last_seen_at = now();
        $link->save();

        $identificador = (string) $validated['identificador'];
        $tipo = strtoupper((string) ($validated['tipo'] ?? 'PTA'));

        $result = $this->syncService->consultar($identificador, $tipo);

        if (! $result['ok']) {
            $code = (string) ($result['code'] ?? 'ruat_error');

            $statusCode = match ($code) {
                'session_expired' => Status::HTTP_BAD_GATEWAY,
                'captcha_required', 'missing_credentials' => Status::HTTP_UNPROCESSABLE_ENTITY,
                'login_failed' => Status::HTTP_UNAUTHORIZED,
                default => Status::HTTP_BAD_GATEWAY,
            };

            return response()->json([
                'status' => 'error',
                'code' => $code,
                'message' => $result['message'] ?? 'Error consultando RUAT',
            ], $statusCode);
        }

        /** @var Vehicle $vehicle */
        $vehicle = $result['vehicle'];

        return response()->json([
            'status' => 'ok',
            'source' => 'ruat',
            'identificador' => $identificador,
            'tipo' => $tipo,
            'total' => $result['data'] === [] ? 0 : 1,
            'data' => $result['data'],
            'campos' => $result['campos'] ?? [],
            'vehicle' => new VehicleResource($vehicle),
            'created' => (bool) $result['created'],
            'updated' => (bool) $result['updated'],
        ]);
    }
}
