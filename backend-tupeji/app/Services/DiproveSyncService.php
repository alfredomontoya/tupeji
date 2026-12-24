<?php

declare(strict_types=1);

namespace App\Services;

use App\DiproveClient;
use App\Models\DiproveLookup;
use App\Models\DiproveRecord;
use Throwable;

class DiproveSyncService
{
    public function __construct(private readonly DiproveClient $client) {}

    /**
     * Consulta DIPROVE y guarda auditoría + registro.
     *
     * @return array<string, mixed>
     */
    public function consultar(int $telegramUserId, ?int $userId, string $identificador): array
    {
        $started = microtime(true);
        $placa = strtoupper(trim($identificador));

        try {
            $result = $this->client->search($placa);
        } catch (Throwable $exception) {
            $lookup = $this->createLookup($telegramUserId, $userId, $placa, 'error', 'diprove_exception', $exception->getMessage(), $started);

            return [
                'ok' => false,
                'code' => 'diprove_exception',
                'message' => $exception->getMessage(),
                'lookup_id' => $lookup->id,
                'record' => null,
            ];
        }

        if (! $result['ok']) {
            $lookup = $this->createLookup(
                $telegramUserId,
                $userId,
                $placa,
                'error',
                (string) ($result['code'] ?? 'diprove_error'),
                (string) ($result['message'] ?? 'No se pudo consultar DIPROVE'),
                $started,
            );

            return [
                'ok' => false,
                'code' => (string) ($result['code'] ?? 'diprove_error'),
                'message' => (string) ($result['message'] ?? 'No se pudo consultar DIPROVE'),
                'lookup_id' => $lookup->id,
                'record' => null,
            ];
        }

        /** @var array<string, mixed> $data */
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];

        return $this->persistSnapshot($telegramUserId, $userId, $placa, $data, $started);
    }

    /**
     * Persiste un snapshot DIPROVE ya consultado.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function persistSnapshot(int $telegramUserId, ?int $userId, string $identificador, array $data, ?float $started = null): array
    {
        $started ??= microtime(true);
        $placa = strtoupper(trim($identificador));

        $needsLoginFlow = (bool) ($data['_adapter_needs_login_flow'] ?? false);
        unset($data['_adapter_needs_login_flow']);

        $hasStructured = $this->nullableString($data['clase'] ?? null) !== null
            || $this->nullableString($data['marca'] ?? null) !== null
            || $this->nullableString($data['chasis_vin'] ?? null) !== null
            || $this->nullableString($data['motor'] ?? null) !== null
            || $this->nullableString($data['anio'] ?? null) !== null
            || (is_array($data['datos_tecnicos'] ?? null) && $data['datos_tecnicos'] !== [])
            || (is_array($data['resultado_peritaje'] ?? null) && $data['resultado_peritaje'] !== [])
            || (is_array($data['pestanas_inferiores'] ?? null) && $data['pestanas_inferiores'] !== [])
            || is_array($data['foto'] ?? null);

        if ($needsLoginFlow || ! $hasStructured) {
            $message = 'DIPROVE respondió pero no se pudieron leer datos de la placa. Puede requerir inicio de sesión o ajuste del adaptador WebDirect (pestañas/frames).';
            if ($needsLoginFlow) {
                $message = 'DIPROVE requiere inicio de sesión en WebDirect; el adaptador no pudo completar el acceso automático para esta consulta.';
            }

            $lookup = $this->createLookup(
                $telegramUserId,
                $userId,
                $placa,
                'error',
                'diprove_not_parsed',
                $message,
                $started,
            );

            return [
                'ok' => false,
                'code' => 'diprove_not_parsed',
                'message' => $message,
                'lookup_id' => $lookup->id,
                'record' => null,
            ];
        }

        $lookup = $this->createLookup(
            $telegramUserId,
            $userId,
            $placa,
            'ok',
            null,
            'Consulta DIPROVE registrada',
            $started,
        );

        $record = DiproveRecord::query()->create([
            'diprove_lookup_id' => $lookup->id,
            'placa' => $placa,
            'clase' => $this->nullableString($data['clase'] ?? null),
            'anio' => $this->nullableString($data['anio'] ?? null),
            'marca' => $this->nullableString($data['marca'] ?? null),
            'chasis_vin' => $this->nullableString($data['chasis_vin'] ?? null),
            'motor' => $this->nullableString($data['motor'] ?? null),
            'datos_tecnicos' => is_array($data['datos_tecnicos'] ?? null) ? $data['datos_tecnicos'] : null,
            'resultado_peritaje' => is_array($data['resultado_peritaje'] ?? null) ? $data['resultado_peritaje'] : null,
            'foto' => is_array($data['foto'] ?? null) ? $data['foto'] : null,
            'pestanas_inferiores' => is_array($data['pestanas_inferiores'] ?? null) ? $data['pestanas_inferiores'] : null,
            'raw_payload' => is_array($data['raw_payload'] ?? null) ? $data['raw_payload'] : ($data ?: null),
            'fetched_at' => now(),
        ]);

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Consulta DIPROVE guardada',
            'lookup_id' => $lookup->id,
            'record' => $record,
            'fetched_at' => $lookup->fetched_at?->toISOString(),
        ];
    }

    private function createLookup(
        int $telegramUserId,
        ?int $userId,
        string $placa,
        string $status,
        ?string $errorCode,
        string $message,
        float $started,
    ): DiproveLookup {
        return DiproveLookup::query()->create([
            'user_id' => $userId,
            'telegram_user_id' => $telegramUserId,
            'identificador' => $placa,
            'source' => 'diprove',
            'status' => $status,
            'error_code' => $errorCode,
            'message' => $message,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'fetched_at' => now(),
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
