<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TelegramLink;
use App\Services\BsisaSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as Status;

class BotBsisaController extends Controller
{
    public function __construct(private readonly BsisaSyncService $syncService) {}

    public function buscar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'categoria' => ['nullable', 'string', 'max:20'],
            'tipo_consulta' => ['nullable', 'string', 'max:20'],
        ]);

        $link = $this->authorizedLink((int) $validated['telegram_user_id']);

        if ($link === null) {
            return $this->notLinked();
        }

        $result = $this->syncService->consultar(
            (int) $validated['telegram_user_id'],
            $link->user_id,
            strtoupper(trim((string) $validated['identificador'])),
            (string) ($validated['categoria'] ?? 'todos'),
            (string) ($validated['tipo_consulta'] ?? 'Placa'),
        );

        if (! $result['ok']) {
            return $this->upstreamError($result, 'Error consultando BSISA');
        }

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa',
            'query_id' => $result['query_id'],
            'identificador' => (string) $validated['identificador'],
            'total' => (int) ($result['total'] ?? 0),
            'data' => $result['data'] ?? [],
        ]);
    }

    public function historial(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'tipo_identificador' => ['nullable', 'string', 'max:20'],
            'modalidad' => ['nullable', 'string', 'max:30'],
            'fecha_desde' => ['nullable', 'date_format:d/m/Y'],
            'fecha_hasta' => ['nullable', 'date_format:d/m/Y'],
        ]);

        $modalidad = mb_strtolower(trim((string) ($validated['modalidad'] ?? 'rango')), 'UTF-8');
        $fechaDesde = isset($validated['fecha_desde']) ? (string) $validated['fecha_desde'] : null;
        $fechaHasta = isset($validated['fecha_hasta']) ? (string) $validated['fecha_hasta'] : null;

        if (in_array($modalidad, ['rango', 'rango_fechas'], true)
            && ($fechaDesde === null || $fechaHasta === null)) {
            return response()->json([
                'status' => 'error',
                'code' => 'invalid_range',
                'message' => 'Debe enviar fecha_desde y fecha_hasta en formato dd/mm/aaaa.',
            ], Status::HTTP_UNPROCESSABLE_ENTITY);
        }

        $link = $this->authorizedLink((int) $validated['telegram_user_id']);

        if ($link === null) {
            return $this->notLinked();
        }

        $result = $this->syncService->historial(
            (int) $validated['telegram_user_id'],
            $link->user_id,
            strtoupper(trim((string) $validated['identificador'])),
            (string) ($validated['tipo_identificador'] ?? 'placa'),
            $modalidad,
            $fechaDesde,
            $fechaHasta,
        );

        if (! $result['ok']) {
            return $this->upstreamError($result, 'Error consultando el historial de consumo BSISA');
        }

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa_historial',
            'query_id' => $result['query_id'],
            'identificador' => strtoupper(trim((string) $validated['identificador'])),
            'tipo_identificador' => mb_strtolower(trim((string) ($validated['tipo_identificador'] ?? 'placa')), 'UTF-8'),
            'modalidad' => $modalidad,
            'total' => (int) ($result['total'] ?? 0),
            'data' => $result['data'] ?? [],
        ]);
    }

    public function fila(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'row_token' => ['required', 'integer', 'min:1'],
        ]);

        if ($this->authorizedLink((int) $validated['telegram_user_id']) === null) {
            return $this->notLinked();
        }

        $result = $this->syncService->prepareRow(
            (int) $validated['telegram_user_id'],
            (int) $validated['row_token'],
        );

        if (! $result['ok']) {
            return response()->json([
                'status' => 'error',
                'code' => $result['code'] ?? 'not_found',
                'message' => $result['message'] ?? 'No se encontró la fila BSISA solicitada',
            ], Status::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa',
            ...$result['data'],
        ]);
    }

    public function marcas(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'row_tokens' => ['required', 'array', 'min:1', 'max:8'],
            'row_tokens.*' => ['integer', 'min:1'],
        ]);

        if ($this->authorizedLink((int) $validated['telegram_user_id']) === null) {
            return $this->notLinked();
        }

        /** @var list<int> $rowTokens */
        $rowTokens = array_values(array_map('intval', $validated['row_tokens']));

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa',
            'marcas' => $this->syncService->marcasParaFilas((int) $validated['telegram_user_id'], $rowTokens),
        ]);
    }

    public function imagenes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'file_ids' => ['required', 'array', 'min:1', 'max:10'],
            'file_ids.*' => ['integer', 'min:1'],
        ]);

        if ($this->authorizedLink((int) $validated['telegram_user_id']) === null) {
            return $this->notLinked();
        }

        /** @var list<int> $fileIds */
        $fileIds = array_values(array_map('intval', $validated['file_ids']));

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa',
            'files' => $this->syncService->filesForUser((int) $validated['telegram_user_id'], $fileIds),
        ]);
    }

    public function kardex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'file_id' => ['required', 'integer', 'min:1'],
        ]);

        if ($this->authorizedLink((int) $validated['telegram_user_id']) === null) {
            return $this->notLinked();
        }

        $files = $this->syncService->filesForUser(
            (int) $validated['telegram_user_id'],
            [(int) $validated['file_id']],
        );

        if ($files === []) {
            return response()->json([
                'status' => 'error',
                'code' => 'not_found',
                'message' => 'No se encontró el kardex solicitado',
            ], Status::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa',
            'file' => $files[0],
        ]);
    }

    private function authorizedLink(int $telegramUserId): ?TelegramLink
    {
        /** @var TelegramLink|null $link */
        $link = TelegramLink::query()->with('user')->where('telegram_user_id', $telegramUserId)->first();

        if ($link === null || ! $link->isActiveForApprovedUser()) {
            return null;
        }

        $link->last_seen_at = now();
        $link->save();

        return $link;
    }

    private function notLinked(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Usuario de Telegram no vinculado o no aprobado',
            'code' => 'not_linked',
        ], Status::HTTP_FORBIDDEN);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function upstreamError(array $result, string $fallbackMessage): JsonResponse
    {
        $code = (string) ($result['code'] ?? 'bsisa_error');

        $statusCode = match ($code) {
            'session_expired' => Status::HTTP_BAD_GATEWAY,
            'missing_credentials' => Status::HTTP_UNPROCESSABLE_ENTITY,
            'login_failed' => Status::HTTP_UNAUTHORIZED,
            'invalid_identifier_type', 'invalid_period', 'invalid_range', 'period_too_long', 'upstream_validation' => Status::HTTP_UNPROCESSABLE_ENTITY,
            default => Status::HTTP_BAD_GATEWAY,
        };

        return response()->json([
            'status' => 'error',
            'code' => $code,
            'message' => $result['message'] ?? $fallbackMessage,
        ], $statusCode);
    }
}
