<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\BotPlateLookup;
use App\Models\ConsultationLog;
use App\Models\DiproveRecord;
use App\Models\TelegramLink;
use App\Models\Vehicle;
use App\Services\BsisaSyncService;
use App\Services\DiproveSyncService;
use App\Services\RuatVehicleSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as Status;
use Throwable;

class BotPlateLookupController extends Controller
{
    public function __construct(
        private readonly RuatVehicleSyncService $ruatSyncService,
        private readonly BsisaSyncService $bsisaSyncService,
        private readonly DiproveSyncService $diproveSyncService,
    ) {}

    public function consultar(Request $request): JsonResponse
    {
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'tipo' => ['nullable', 'string', 'max:10'],
        ]);

        $link = TelegramLink::query()
            ->where('telegram_user_id', $validated['telegram_user_id'])
            ->first();

        if ($link === null || ! $link->isActiveForApprovedUser()) {
            return response()->json([
                'status' => 'error',
                'code' => 'not_linked',
                'message' => 'Usuario de Telegram no vinculado o no aprobado',
            ], Status::HTTP_FORBIDDEN);
        }

        $link->last_seen_at = now();
        $link->save();

        $started = microtime(true);
        $identificador = strtoupper(trim((string) $validated['identificador']));
        $tipo = strtoupper(trim((string) ($validated['tipo'] ?? 'PTA')));

        $ruat = $this->consultarRuat($identificador, $tipo);
        $bsisa = $this->consultarBsisa((int) $validated['telegram_user_id'], (int) $link->user_id, $identificador);
        $diprove = $this->consultarDiprove((int) $validated['telegram_user_id'], (int) $link->user_id, $identificador);

        $lookup = BotPlateLookup::query()->create([
            'user_id' => $link->user_id,
            'telegram_user_id' => $validated['telegram_user_id'],
            'identificador' => $identificador,
            'tipo' => $tipo,
            'ruat_status' => $ruat['ok'] ? 'ok' : 'error',
            'ruat_error_code' => $ruat['code'],
            'ruat_vehicle_id' => $ruat['vehicle_id'] ?? null,
            'ruat_total' => $ruat['total'] ?? 0,
            'bsisa_status' => $bsisa['ok'] ? 'ok' : 'error',
            'bsisa_error_code' => $bsisa['code'],
            'bsisa_query_id' => $bsisa['query_id'] ?? null,
            'bsisa_total' => $bsisa['total'] ?? 0,
            'diprove_status' => $diprove['ok'] ? 'ok' : 'error',
            'diprove_error_code' => $diprove['code'],
            'diprove_lookup_id' => $diprove['lookup_id'] ?? null,
            'diprove_total' => $diprove['total'] ?? 0,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return response()->json([
            'status' => 'ok',
            'source' => 'plate_lookup',
            'lookup_id' => $lookup->id,
            'identificador' => $identificador,
            'tipo' => $tipo,
            'ruat' => [
                'ok' => $ruat['ok'],
                'code' => $ruat['code'],
                'message' => $ruat['message'],
                'total' => $ruat['total'] ?? 0,
                'data' => $ruat['data'] ?? [],
                'campos' => $ruat['campos'] ?? [],
                'vehicle' => isset($ruat['vehicle']) ? new VehicleResource($ruat['vehicle']) : null,
                'created' => (bool) ($ruat['created'] ?? false),
                'updated' => (bool) ($ruat['updated'] ?? false),
                'updated_at' => isset($ruat['vehicle']) && $ruat['vehicle']?->updated_at ? $ruat['vehicle']->updated_at->toISOString() : null,
            ],
            'bsisa' => [
                'ok' => $bsisa['ok'],
                'code' => $bsisa['code'],
                'message' => $bsisa['message'],
                'query_id' => $bsisa['query_id'] ?? null,
                'total' => $bsisa['total'] ?? 0,
                'data' => $bsisa['data'] ?? [],
            ],
            'diprove' => [
                'ok' => $diprove['ok'],
                'code' => $diprove['code'],
                'message' => $diprove['message'],
                'lookup_id' => $diprove['lookup_id'] ?? null,
                'total' => $diprove['total'] ?? 0,
                'record' => $diprove['record'] ?? null,
                'fetched_at' => $diprove['fetched_at'] ?? null,
            ],
        ]);
    }

    /**
     * Registra una consulta realizada desde el bot sin volver a consultar las fuentes externas.
     */
    public function registrar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'tipo' => ['nullable', 'string', 'max:10'],
            'duration_ms' => ['nullable', 'integer', 'min:0'],
            'resultados' => ['nullable', 'array'],
            'resultados.ruat' => ['nullable', 'array'],
            'resultados.ruat.status' => ['nullable', 'string', 'in:ok,empty,error,blocked,skipped'],
            'resultados.ruat.code' => ['nullable', 'string', 'max:60'],
            'resultados.ruat.total' => ['nullable', 'integer', 'min:0'],
            'resultados.ruat.record_id' => ['nullable', 'integer', 'min:1'],
            'resultados.bsisa' => ['nullable', 'array'],
            'resultados.bsisa.status' => ['nullable', 'string', 'in:ok,empty,error,blocked,skipped'],
            'resultados.bsisa.code' => ['nullable', 'string', 'max:60'],
            'resultados.bsisa.total' => ['nullable', 'integer', 'min:0'],
            'resultados.bsisa.record_id' => ['nullable', 'integer', 'min:1'],
            'resultados.diprove' => ['nullable', 'array'],
            'resultados.diprove.status' => ['nullable', 'string', 'in:ok,empty,error,blocked,skipped'],
            'resultados.diprove.code' => ['nullable', 'string', 'max:60'],
            'resultados.diprove.total' => ['nullable', 'integer', 'min:0'],
            'resultados.diprove.record_id' => ['nullable', 'integer', 'min:1'],
            'eventos' => ['nullable', 'array'],
            'eventos.*.aplicacion' => ['required', 'string', 'in:RUAT,BSISA,DIPROVE'],
            'eventos.*.dato_consultado' => ['required', 'string', 'max:120'],
            'eventos.*.comando' => ['nullable', 'string', 'max:40'],
            'eventos.*.estatus' => ['nullable', 'string', 'max:20'],
        ]);

        $link = TelegramLink::query()
            ->where('telegram_user_id', $validated['telegram_user_id'])
            ->first();

        if ($link === null || ! $link->isActiveForApprovedUser()) {
            return response()->json([
                'status' => 'error',
                'code' => 'not_linked',
                'message' => 'Usuario de Telegram no vinculado o no aprobado',
            ], Status::HTTP_FORBIDDEN);
        }

        $link->last_seen_at = now();
        $link->save();

        /** @var array<string, array<string, mixed>> $resultados */
        $resultados = is_array($validated['resultados'] ?? null) ? $validated['resultados'] : [];
        $ruat = is_array($resultados['ruat'] ?? null) ? $resultados['ruat'] : [];
        $bsisa = is_array($resultados['bsisa'] ?? null) ? $resultados['bsisa'] : [];
        $diprove = is_array($resultados['diprove'] ?? null) ? $resultados['diprove'] : [];

        $lookup = BotPlateLookup::query()->create([
            'user_id' => $link->user_id,
            'telegram_user_id' => $validated['telegram_user_id'],
            'identificador' => strtoupper(trim((string) $validated['identificador'])),
            'tipo' => strtoupper(trim((string) ($validated['tipo'] ?? 'PTA'))) ?: 'PTA',
            'ruat_status' => (string) ($ruat['status'] ?? 'skipped'),
            'ruat_error_code' => $ruat['code'] ?? null,
            'ruat_vehicle_id' => $ruat['record_id'] ?? null,
            'ruat_total' => (int) ($ruat['total'] ?? 0),
            'bsisa_status' => (string) ($bsisa['status'] ?? 'skipped'),
            'bsisa_error_code' => $bsisa['code'] ?? null,
            'bsisa_query_id' => $bsisa['record_id'] ?? null,
            'bsisa_total' => (int) ($bsisa['total'] ?? 0),
            'diprove_status' => (string) ($diprove['status'] ?? 'skipped'),
            'diprove_error_code' => $diprove['code'] ?? null,
            'diprove_lookup_id' => $diprove['record_id'] ?? null,
            'diprove_total' => (int) ($diprove['total'] ?? 0),
            'duration_ms' => (int) ($validated['duration_ms'] ?? 0),
        ]);

        $this->logConsultations($link, $validated);

        return response()->json([
            'status' => 'ok',
            'lookup_id' => $lookup->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function logConsultations(TelegramLink $link, array $validated): void
    {
        /** @var list<array<string, mixed>> $eventos */
        $eventos = is_array($validated['eventos'] ?? null) ? $validated['eventos'] : [];

        if ($eventos === []) {
            /** @var array<string, array<string, mixed>> $resultados */
            $resultados = is_array($validated['resultados'] ?? null) ? $validated['resultados'] : [];
            $identificador = strtoupper(trim((string) $validated['identificador']));
            foreach (['ruat' => 'RUAT', 'bsisa' => 'BSISA', 'diprove' => 'DIPROVE'] as $key => $app) {
                $resultado = is_array($resultados[$key] ?? null) ? $resultados[$key] : [];
                $estatus = (string) ($resultado['status'] ?? 'skipped');
                if ($estatus === 'skipped') {
                    continue;
                }
                $eventos[] = [
                    'aplicacion' => $app,
                    'dato_consultado' => $identificador,
                    'comando' => '/'.$key,
                    'estatus' => $estatus,
                ];
            }
        }

        foreach ($eventos as $evento) {
            ConsultationLog::query()->create([
                'user_id' => $link->user_id,
                'telegram_user_id' => $validated['telegram_user_id'],
                'username' => $link->user?->username,
                'aplicacion' => strtoupper((string) $evento['aplicacion']),
                'dato_consultado' => strtoupper(trim((string) $evento['dato_consultado'])),
                'comando' => $evento['comando'] ?? null,
                'estatus' => (string) ($evento['estatus'] ?? 'ok'),
                'fecha_hora' => now(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function consultarRuat(string $identificador, string $tipo): array
    {
        try {
            $result = $this->ruatSyncService->consultar($identificador, $tipo);
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'code' => 'ruat_exception',
                'message' => $exception->getMessage(),
            ];
        }

        if (! $result['ok']) {
            return [
                'ok' => false,
                'code' => (string) ($result['code'] ?? 'ruat_error'),
                'message' => (string) ($result['message'] ?? 'Error consultando RUAT'),
            ];
        }

        /** @var Vehicle $vehicle */
        $vehicle = $result['vehicle'];

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Datos RUAT obtenidos',
            'total' => $result['data'] === [] ? 0 : 1,
            'data' => $result['data'] ?? [],
            'campos' => $result['campos'] ?? [],
            'vehicle' => $vehicle,
            'vehicle_id' => $vehicle->id,
            'created' => (bool) ($result['created'] ?? false),
            'updated' => (bool) ($result['updated'] ?? false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function consultarDiprove(int $telegramUserId, int $userId, string $identificador): array
    {
        try {
            $result = $this->diproveSyncService->consultar($telegramUserId, $userId, $identificador);
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'code' => 'diprove_exception',
                'message' => $exception->getMessage(),
                'total' => 0,
            ];
        }

        /** @var DiproveRecord|null $record */
        $record = $result['record'] ?? null;

        if (! $result['ok']) {
            return [
                'ok' => false,
                'code' => (string) ($result['code'] ?? 'diprove_error'),
                'message' => (string) ($result['message'] ?? 'Error consultando DIPROVE'),
                'lookup_id' => $result['lookup_id'] ?? null,
                'total' => 0,
                'record' => null,
                'fetched_at' => null,
            ];
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => (string) ($result['message'] ?? 'Consulta DIPROVE guardada'),
            'lookup_id' => $result['lookup_id'] ?? null,
            'total' => $record === null ? 0 : 1,
            'record' => $record === null ? null : [
                'placa' => $record->placa,
                'clase' => $record->clase,
                'anio' => $record->anio,
                'marca' => $record->marca,
                'chasis_vin' => $record->chasis_vin,
                'motor' => $record->motor,
                'datos_tecnicos' => $record->datos_tecnicos ?? [],
                'resultado_peritaje' => $record->resultado_peritaje ?? [],
                'foto' => $record->foto,
                'pestanas_inferiores' => $record->pestanas_inferiores ?? [],
                'fetched_at' => $record->fetched_at?->toISOString(),
            ],
            'fetched_at' => $record?->fetched_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function consultarBsisa(int $telegramUserId, int $userId, string $identificador): array
    {
        try {
            $result = $this->bsisaSyncService->consultar(
                $telegramUserId,
                $userId,
                $identificador,
                'todos',
                'Placa',
            );
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'code' => 'bsisa_exception',
                'message' => $exception->getMessage(),
            ];
        }

        if (! $result['ok']) {
            return [
                'ok' => false,
                'code' => (string) ($result['code'] ?? 'bsisa_error'),
                'message' => (string) ($result['message'] ?? 'Error consultando BSISA'),
                'query_id' => $result['query_id'] ?? null,
            ];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = is_array($result['data'] ?? null) ? $result['data'] : [];

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Datos BSISA obtenidos',
            'query_id' => $result['query_id'] ?? null,
            'total' => count($rows),
            'data' => $rows,
        ];
    }
}
