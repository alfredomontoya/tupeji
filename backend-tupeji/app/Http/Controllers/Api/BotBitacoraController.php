<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TelegramLink;
use App\Services\ConsultationLogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as Status;

class BotBitacoraController extends Controller
{
    public function consultar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'usuario' => ['required', 'string', 'max:80'],
            'filtro' => ['required', 'string', 'in:hoy,mes,fecha,rango'],
            'fecha' => ['nullable', 'string', 'max:10'],
            'fecha_fin' => ['nullable', 'string', 'max:10'],
        ]);

        $link = TelegramLink::query()
            ->with('user')
            ->where('telegram_user_id', $validated['telegram_user_id'])
            ->first();

        if ($link === null || ! $link->isActiveForApprovedUser() || ! $link->user->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'code' => 'forbidden',
                'message' => 'Solo los usuarios administradores pueden consultar la bitácora',
            ], Status::HTTP_FORBIDDEN);
        }

        try {
            $result = ConsultationLogQuery::run(
                trim((string) $validated['usuario']),
                (string) $validated['filtro'],
                $validated['fecha'] ?? null,
                $validated['fecha_fin'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'status' => 'error',
                'code' => 'invalid_date',
                'message' => $exception->getMessage(),
            ], Status::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'status' => 'ok',
            'usuario' => $result['usuario'],
            'filtro' => $result['filtro'],
            'desde' => $result['desde']->format('d/m/y H:i:s'),
            'hasta' => $result['hasta']->format('d/m/y H:i:s'),
            'total' => $result['logs']->count(),
            'data' => $result['logs']->map(fn ($log): array => [
                'id' => $log->id,
                'usuario' => $log->username ?? $log->user?->username,
                'aplicacion' => $log->aplicacion,
                'dato_consultado' => $log->dato_consultado,
                'comando' => $log->comando,
                'estatus' => $log->estatus,
                'fecha_hora' => $log->fecha_hora?->format('d/m/y H:i:s'),
            ])->all(),
        ]);
    }
}
