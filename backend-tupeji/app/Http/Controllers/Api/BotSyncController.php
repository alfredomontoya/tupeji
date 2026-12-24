<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BotSourceSnapshot;
use App\Models\TelegramLink;
use App\Services\BsisaSyncService;
use App\Services\DiproveSyncService;
use App\Services\RuatVehicleSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response as Status;
use Throwable;

class BotSyncController extends Controller
{
    public function __construct(
        private readonly RuatVehicleSyncService $ruatSyncService,
        private readonly BsisaSyncService $bsisaSyncService,
        private readonly DiproveSyncService $diproveSyncService,
    ) {}

    public function ruat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'client_event_id' => ['required', 'string', 'max:100'],
            'fetched_at' => ['nullable', 'date'],
            'payload' => ['required', 'array'],
        ]);

        return $this->sync('ruat', $validated, function (TelegramLink $link, array $validated): array {
            /** @var array<string, mixed> $payload */
            $payload = $validated['payload'];
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
            $sync = $this->ruatSyncService->persistSnapshot($data, (string) $validated['identificador']);

            return [
                'result' => $sync['created'] ? 'created' : 'updated',
                'record_id' => $sync['vehicle']->id,
            ];
        });
    }

    public function bsisa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'client_event_id' => ['required', 'string', 'max:100'],
            'fetched_at' => ['nullable', 'date'],
            'payload' => ['required', 'array'],
        ]);

        return $this->sync('bsisa', $validated, function (TelegramLink $link, array $validated): array {
            /** @var array<string, mixed> $payload */
            $payload = $validated['payload'];
            /** @var list<array<string, mixed>> $rows */
            $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $result = $this->bsisaSyncService->persistSnapshot(
                (int) $validated['telegram_user_id'],
                (int) $link->user_id,
                (string) $validated['identificador'],
                (string) ($payload['categoria'] ?? 'todos'),
                (string) ($payload['tipo_consulta'] ?? 'Placa'),
                $rows,
            );

            return [
                'result' => 'updated',
                'record_id' => $result['query_id'] ?? null,
                'total' => $result['total'] ?? 0,
            ];
        });
    }

    public function diprove(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'client_event_id' => ['required', 'string', 'max:100'],
            'fetched_at' => ['nullable', 'date'],
            'payload' => ['required', 'array'],
        ]);

        return $this->sync('diprove', $validated, function (TelegramLink $link, array $validated): array {
            /** @var array<string, mixed> $payload */
            $payload = $validated['payload'];
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
            $result = $this->diproveSyncService->persistSnapshot(
                (int) $validated['telegram_user_id'],
                (int) $link->user_id,
                (string) $validated['identificador'],
                $data,
            );

            return [
                'result' => ($result['ok'] ?? false) ? 'updated' : 'error',
                'record_id' => $result['lookup_id'] ?? null,
                'ok' => (bool) ($result['ok'] ?? false),
                'code' => $result['code'] ?? null,
                'message' => $result['message'] ?? null,
            ];
        });
    }

    public function consumo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'client_event_id' => ['required', 'string', 'max:100'],
            'fetched_at' => ['nullable', 'date'],
            'payload' => ['required', 'array'],
        ]);

        return $this->sync('consumo', $validated, function (TelegramLink $link, array $validated): array {
            /** @var array<string, mixed> $payload */
            $payload = $validated['payload'];
            /** @var list<array<string, mixed>> $rows */
            $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $result = $this->bsisaSyncService->persistConsumptionSnapshot(
                (int) $validated['telegram_user_id'],
                (int) $link->user_id,
                (string) $validated['identificador'],
                (string) ($payload['tipo_identificador'] ?? 'placa'),
                (string) ($payload['modalidad'] ?? 'ultimos_12'),
                isset($payload['fecha_desde']) ? (string) $payload['fecha_desde'] : null,
                isset($payload['fecha_hasta']) ? (string) $payload['fecha_hasta'] : null,
                $rows,
            );

            return [
                'result' => 'updated',
                'record_id' => $result['query_id'] ?? null,
                'total' => $result['total'] ?? 0,
            ];
        });
    }

    /**
     * Consulta pública de deuda: no exige vínculo ni rol, guarda solo el snapshot
     * en bot_source_snapshots sin tocar vehicles.
     */
    public function deuda(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'client_event_id' => ['required', 'string', 'max:100'],
            'fetched_at' => ['nullable', 'date'],
            'payload' => ['required', 'array'],
        ]);

        return $this->sync('deuda', $validated, function (?TelegramLink $link, array $validated): array {
            return ['result' => 'updated'];
        }, allowAnonymous: true);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  callable(?TelegramLink, array<string, mixed>): array<string, mixed>  $handler
     */
    private function sync(string $source, array $validated, callable $handler, bool $allowAnonymous = false): JsonResponse
    {
        $link = TelegramLink::query()->where('telegram_user_id', $validated['telegram_user_id'])->first();
        if (! $allowAnonymous && ($link === null || ! $link->isActiveForApprovedUser())) {
            return response()->json([
                'status' => 'error',
                'code' => 'not_linked',
                'message' => 'Usuario de Telegram no vinculado o no aprobado',
            ], Status::HTTP_FORBIDDEN);
        }
        if ($link !== null && ! $link->isActiveForApprovedUser()) {
            $link = null;
        }

        $eventId = (string) $validated['client_event_id'];
        $existing = BotSourceSnapshot::query()->where('client_event_id', $eventId)->first();
        if ($existing !== null) {
            return response()->json([
                'status' => 'ok',
                'source' => $source,
                'result' => 'duplicate',
                'fetched_at' => $existing->fetched_at?->toISOString(),
            ]);
        }

        try {
            $result = $handler($link, $validated);
        } catch (Throwable $exception) {
            return response()->json([
                'status' => 'error',
                'code' => 'sync_failed',
                'message' => $exception->getMessage(),
            ], Status::HTTP_INTERNAL_SERVER_ERROR);
        }

        $fetchedAt = isset($validated['fetched_at']) ? Carbon::parse((string) $validated['fetched_at']) : now();

        BotSourceSnapshot::query()->create([
            'user_id' => $link?->user_id,
            'telegram_user_id' => $validated['telegram_user_id'],
            'source' => $source,
            'identificador' => strtoupper(trim((string) $validated['identificador'])),
            'client_event_id' => $eventId,
            'result' => (string) ($result['result'] ?? 'updated'),
            'payload' => $validated['payload'],
            'fetched_at' => $fetchedAt,
        ]);

        return response()->json([
            'status' => 'ok',
            'source' => $source,
            'fetched_at' => $fetchedAt->toISOString(),
            ...$result,
        ]);
    }
}
