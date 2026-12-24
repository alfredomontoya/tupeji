<?php

declare(strict_types=1);

namespace App\Services;

use App\BsisaClient;
use App\Models\BsisaConsumption;
use App\Models\BsisaConsumptionQuery;
use App\Models\BsisaFile;
use App\Models\BsisaFileBlob;
use App\Models\BsisaQuery;
use App\Models\BsisaQueryResult;
use App\Models\BsisaVehicle;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;

class BsisaSyncService
{
    public function __construct(private readonly BsisaClient $client) {}

    /**
     * Consulta BSISA, guarda la auditoría y las filas devueltas.
     *
     * @return array<string, mixed>
     */
    public function consultar(
        int $telegramUserId,
        ?int $userId,
        string $identificador,
        string $categoria,
        string $tipoConsulta,
    ): array {
        $started = microtime(true);
        $result = $this->client->search($identificador, $categoria, $tipoConsulta);

        if (! $result['ok']) {
            $query = $this->createQuery(
                $telegramUserId,
                $userId,
                $identificador,
                $categoria,
                $tipoConsulta,
                0,
                'error',
                (string) ($result['code'] ?? 'bsisa_error'),
                $started,
            );

            return [
                ...$result,
                'query_id' => $query->id,
            ];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = is_array($result['data'] ?? null) ? $result['data'] : [];

        return $this->persistSnapshot($telegramUserId, $userId, $identificador, $categoria, $tipoConsulta, $rows, $started);
    }

    /**
     * Persiste filas BSISA ya consultadas.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function persistSnapshot(
        int $telegramUserId,
        ?int $userId,
        string $identificador,
        string $categoria,
        string $tipoConsulta,
        array $rows,
        ?float $started = null,
    ): array {
        $started ??= microtime(true);

        $query = $this->createQuery(
            $telegramUserId,
            $userId,
            $identificador,
            $categoria,
            $tipoConsulta,
            count($rows),
            'ok',
            null,
            $started,
        );

        $stored = [];

        foreach ($rows as $position => $row) {
            $vehicle = $this->persistVehicle(is_array($row) ? $row : []);
            $this->persistResult($query, $vehicle, $position, is_array($row) ? $row : []);
            $stored[] = $this->publicRow($vehicle);
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Consulta BSISA guardada',
            'query_id' => $query->id,
            'total' => count($stored),
            'data' => $stored,
            'stored' => count($stored),
        ];
    }

    /**
     * Consulta el historial de consumo, guarda la auditoría y las filas devueltas.
     *
     * @return array<string, mixed>
     */
    public function historial(
        int $telegramUserId,
        ?int $userId,
        string $identificador,
        string $tipoIdentificador,
        string $modalidad,
        ?string $fechaDesde,
        ?string $fechaHasta,
    ): array {
        $started = microtime(true);
        $identificador = strtoupper(trim($identificador));
        $tipoIdentificador = mb_strtolower(trim($tipoIdentificador), 'UTF-8');
        $modalidad = mb_strtolower(trim($modalidad), 'UTF-8');

        $result = $this->client->searchConsumption(
            $identificador,
            $tipoIdentificador,
            $modalidad,
            $fechaDesde,
            $fechaHasta,
        );

        if (! $result['ok']) {
            $query = $this->createConsumptionQuery(
                $telegramUserId,
                $userId,
                $identificador,
                $tipoIdentificador,
                $modalidad,
                $fechaDesde,
                $fechaHasta,
                0,
                'error',
                (string) ($result['code'] ?? 'bsisa_error'),
                $started,
            );

            return [
                ...$result,
                'query_id' => $query->id,
            ];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = is_array($result['data'] ?? null) ? $result['data'] : [];

        return $this->persistConsumptionSnapshot(
            $telegramUserId,
            $userId,
            $identificador,
            $tipoIdentificador,
            $modalidad,
            $fechaDesde,
            $fechaHasta,
            $rows,
            $started,
        );
    }

    /**
     * Persiste historial de consumo BSISA ya consultado.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function persistConsumptionSnapshot(
        int $telegramUserId,
        ?int $userId,
        string $identificador,
        string $tipoIdentificador,
        string $modalidad,
        ?string $fechaDesde,
        ?string $fechaHasta,
        array $rows,
        ?float $started = null,
    ): array {
        $started ??= microtime(true);

        $query = $this->createConsumptionQuery(
            $telegramUserId,
            $userId,
            $identificador,
            $tipoIdentificador,
            $modalidad,
            $fechaDesde,
            $fechaHasta,
            count($rows),
            'ok',
            null,
            $started,
        );

        $stored = [];

        foreach ($rows as $position => $row) {
            $consumption = $this->persistConsumption($query, $position, is_array($row) ? $row : []);
            $stored[] = $this->publicConsumptionRow($consumption);
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Historial de consumo guardado',
            'query_id' => $query->id,
            'total' => count($stored),
            'data' => $stored,
            'stored' => count($stored),
        ];
    }

    /**
     * Obtiene una fila BSISA y guarda sus archivos en la BD la primera vez.
     *
     * @return array<string, mixed>
     */
    public function prepareRow(int $telegramUserId, int $rowToken): array
    {
        /** @var BsisaVehicle|null $vehicle */
        $vehicle = BsisaVehicle::query()->find($rowToken);

        if ($vehicle === null || ! $this->userCanAccessVehicle($telegramUserId, $vehicle->id)) {
            return [
                'ok' => false,
                'code' => 'not_found',
                'message' => 'No se encontró la fila BSISA solicitada',
                'data' => null,
            ];
        }

        $queryId = $this->latestQueryIdForVehicle($vehicle->id, $telegramUserId);
        $raw = is_array($vehicle->raw_data) ? $vehicle->raw_data : [];
        $storedImages = $vehicle->files()->where('kind', 'imagen')->orderBy('position')->get();
        $storedKardex = $vehicle->files()->where('kind', 'kardex')->first();
        $fileError = null;

        if ($storedImages->isEmpty()) {
            $images = $this->client->fetchImages($raw);

            if ($images['ok']) {
                /** @var list<array<string, mixed>> $files */
                $files = $images['data'] ?? [];

                foreach ($files as $position => $file) {
                    $this->storeFile(
                        $vehicle,
                        $queryId,
                        'imagen',
                        $this->imageAccessToken($raw, $position, $file),
                        $file,
                        $position,
                    );
                }

                $storedImages = $vehicle->files()->where('kind', 'imagen')->orderBy('position')->get();
            } else {
                $fileError = (string) ($images['message'] ?? 'No se pudieron descargar las imágenes');
            }
        }

        if ($storedKardex === null) {
            $kardex = $this->client->fetchKardex($raw);

            if ($kardex['ok']) {
                /** @var array<string, mixed> $file */
                $file = $kardex['data'] ?? [];
                $storedKardex = $this->storeFile(
                    $vehicle,
                    $queryId,
                    'kardex',
                    'kardex:'.(string) ($raw['kardex_target'] ?? $vehicle->id),
                    $file,
                    0,
                );
            } elseif ($fileError === null) {
                $fileError = (string) ($kardex['message'] ?? 'No se pudo descargar el kardex');
            }
        }

        if ($storedKardex !== null) {
            $this->updateMarcaFromKardex($vehicle);
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Fila BSISA preparada',
            'data' => [
                'row' => $this->publicRow($vehicle),
                'files' => [
                    'imagenes' => $storedImages->map(fn (BsisaFile $file): array => $this->publicFile($file))->all(),
                    'kardex' => $storedKardex === null ? null : $this->publicFile($storedKardex),
                ],
                'files_error' => $fileError,
            ],
        ];
    }

    /**
     * Carga la marca desde el kardex BSISA para las filas solicitadas.
     *
     * @param  list<int>  $rowTokens
     * @return array<string, string|null>
     */
    public function marcasParaFilas(int $telegramUserId, array $rowTokens): array
    {
        /** @var list<int> $tokens */
        $tokens = array_values(array_unique(array_slice($rowTokens, 0, 8)));
        $marcas = [];

        foreach ($tokens as $token) {
            /** @var BsisaVehicle|null $vehicle */
            $vehicle = BsisaVehicle::query()->find($token);

            if ($vehicle === null || ! $this->userCanAccessVehicle($telegramUserId, $vehicle->id)) {
                continue;
            }

            $marca = $this->updateMarcaFromKardex($vehicle);

            if ($marca === null) {
                /** @var array<string, mixed> $raw */
                $raw = is_array($vehicle->raw_data) ? $vehicle->raw_data : [];
                $kardex = $this->client->fetchKardex($raw);

                if ($kardex['ok']) {
                    /** @var array<string, mixed> $file */
                    $file = $kardex['data'] ?? [];
                    $this->storeFile(
                        $vehicle,
                        $this->latestQueryIdForVehicle($vehicle->id, $telegramUserId),
                        'kardex',
                        'kardex:'.(string) ($raw['kardex_target'] ?? $vehicle->id),
                        $file,
                        0,
                    );
                    $marca = $this->updateMarcaFromKardex($vehicle);
                }
            }

            $marcas[(string) $token] = $marca;
        }

        return $marcas;
    }

    private function updateMarcaFromKardex(BsisaVehicle $vehicle): ?string
    {
        /** @var BsisaFile|null $kardex */
        $kardex = $vehicle->files()->where('kind', 'kardex')->first();

        if ($kardex === null || $kardex->blob === null) {
            return $vehicle->marca;
        }

        $marca = $this->client->parseKardexMarca((string) $kardex->blob->content);

        if ($marca !== null && $marca !== $vehicle->marca) {
            $vehicle->marca = $marca;
            $vehicle->save();
        }

        return $vehicle->marca;
    }

    /**
     * Devuelve los archivos solicitados, validando que pertenezcan al usuario.
     *
     * @param  list<int>  $fileIds
     * @return list<array<string, mixed>>
     */
    public function filesForUser(int $telegramUserId, array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }

        return BsisaFile::query()
            ->with('blob')
            ->whereIn('id', $fileIds)
            ->whereHas('vehicle', function ($query) use ($telegramUserId): void {
                $query->whereHas('results', function ($results) use ($telegramUserId): void {
                    $results->whereHas('bsisaQuery', function ($queries) use ($telegramUserId): void {
                        $queries->where('telegram_user_id', $telegramUserId);
                    });
                });
            })
            ->get()
            ->map(fn (BsisaFile $file): array => [
                'file_id' => $file->id,
                'file_name' => $file->file_name,
                'content_type' => $file->blob->content_type,
                'byte_size' => $file->blob->byte_size,
                'content_base64' => base64_encode($file->blob->content),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function createQuery(
        int $telegramUserId,
        ?int $userId,
        string $identificador,
        string $categoria,
        string $tipoConsulta,
        int $total,
        string $status,
        ?string $errorCode,
        float $started,
    ): BsisaQuery {
        return BsisaQuery::query()->create([
            'user_id' => $userId,
            'telegram_user_id' => $telegramUserId,
            'query' => $identificador,
            'categoria' => $categoria,
            'tipo_consulta' => $tipoConsulta,
            'total' => $total,
            'status' => $status,
            'error_code' => $errorCode,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function createConsumptionQuery(
        int $telegramUserId,
        ?int $userId,
        string $identificador,
        string $tipoIdentificador,
        string $modalidad,
        ?string $fechaDesde,
        ?string $fechaHasta,
        int $total,
        string $status,
        ?string $errorCode,
        float $started,
    ): BsisaConsumptionQuery {
        return BsisaConsumptionQuery::query()->create([
            'user_id' => $userId,
            'telegram_user_id' => $telegramUserId,
            'query' => $identificador,
            'tipo_identificador' => $tipoIdentificador,
            'modalidad' => $modalidad,
            'fecha_desde' => $this->parseDate($fechaDesde),
            'fecha_hasta' => $this->parseDate($fechaHasta),
            'total' => $total,
            'status' => $status,
            'error_code' => $errorCode,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function persistConsumption(BsisaConsumptionQuery $query, int $position, array $row): BsisaConsumption
    {
        /** @var BsisaConsumption $consumption */
        $consumption = BsisaConsumption::query()->create([
            'bsisa_consumption_query_id' => $query->id,
            'position' => $position,
            'eeess' => $this->nullableString($row['eeess'] ?? null),
            'nit_estacion' => $this->nullableString($row['nit_estacion'] ?? null),
            'departamento' => $this->nullableString($row['departamento'] ?? null),
            'producto' => $this->nullableString($row['producto'] ?? null),
            'razon_social' => $this->nullableString($row['razon_social'] ?? null),
            'nit_consumidor' => $this->nullableString($row['nit_consumidor'] ?? null),
            'factura' => $this->nullableString($row['factura'] ?? null),
            'nro_autorizacion' => $this->nullableString($row['nro_autorizacion'] ?? null),
            'codigo_control' => $this->nullableString($row['codigo_control'] ?? null),
            'cantidad' => $this->nullableString($row['cantidad'] ?? null),
            'monto_bs' => $this->nullableString($row['monto_bs'] ?? null),
            'fecha_venta' => $this->parseConsumptionDateTime($row['fecha_venta'] ?? null),
            'placa' => $this->nullableString($row['placa'] ?? null),
            'raw_snapshot' => $row,
        ]);

        return $consumption;
    }

    /** @return array<string, mixed> */
    private function publicConsumptionRow(BsisaConsumption $consumption): array
    {
        return [
            'position' => $consumption->position,
            'eeess' => $consumption->eeess,
            'nit_estacion' => $consumption->nit_estacion,
            'departamento' => $consumption->departamento,
            'producto' => $consumption->producto,
            'razon_social' => $consumption->razon_social,
            'nit_consumidor' => $consumption->nit_consumidor,
            'factura' => $consumption->factura,
            'nro_autorizacion' => $consumption->nro_autorizacion,
            'codigo_control' => $consumption->codigo_control,
            'cantidad' => $consumption->cantidad,
            'monto_bs' => $consumption->monto_bs,
            'fecha_venta' => $consumption->fecha_venta?->format('d/m/Y H:i'),
            'placa' => $consumption->placa,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function persistVehicle(array $row): BsisaVehicle
    {
        $barcode = trim((string) ($row['barcode'] ?? ''));
        $placa = strtoupper(trim((string) ($row['placa'] ?? '')));
        $externalKey = $barcode !== ''
            ? 'barcode:'.$barcode
            : 'row:'.hash('sha256', implode('|', [
                $placa,
                (string) ($row['copia_placa'] ?? ''),
                (string) ($row['fecha_registro'] ?? ''),
            ]));

        /** @var BsisaVehicle $vehicle */
        $vehicle = BsisaVehicle::query()->firstOrNew(['external_key' => $externalKey]);
        $created = ! $vehicle->exists;

        $vehicle->fill([
            'placa' => $placa,
            'barcode' => $barcode !== '' ? $barcode : null,
            'copia_placa' => $this->nullableString($row['copia_placa'] ?? null),
            'lugar_registro' => $this->nullableString($row['lugar_registro'] ?? null),
            'fecha_registro' => $this->parseDate($row['fecha_registro'] ?? null),
            'mensaje' => $this->nullableString($row['mensaje'] ?? null),
            'raw_data' => $row,
        ]);

        if ($created) {
            $vehicle->first_seen_at = now();
        }

        $vehicle->last_seen_at = now();
        $vehicle->save();

        return $vehicle;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function persistResult(BsisaQuery $query, BsisaVehicle $vehicle, int $position, array $row): void
    {
        BsisaQueryResult::query()->create([
            'bsisa_query_id' => $query->id,
            'bsisa_vehicle_id' => $vehicle->id,
            'position' => $position,
            'raw_snapshot' => $row,
        ]);
    }

    /**
     * @param  array<string, mixed>  $file
     */
    private function storeFile(
        BsisaVehicle $vehicle,
        ?int $queryId,
        string $kind,
        string $accessToken,
        array $file,
        int $position,
    ): BsisaFile {
        $content = (string) ($file['content'] ?? '');
        $sha256 = hash('sha256', $content);

        /** @var BsisaFileBlob $blob */
        $blob = BsisaFileBlob::query()->firstOrCreate([
            'sha256' => $sha256,
        ], [
            'content' => $content,
            'content_type' => (string) ($file['content_type'] ?? 'application/octet-stream'),
            'byte_size' => strlen($content),
        ]);

        /** @var BsisaFile $record */
        $record = BsisaFile::query()->firstOrCreate([
            'bsisa_vehicle_id' => $vehicle->id,
            'kind' => $kind,
            'access_token' => $accessToken,
        ], [
            'bsisa_query_id' => $queryId,
            'blob_id' => $blob->id,
            'file_name' => (string) ($file['file_name'] ?? 'bsisa'),
            'position' => $position,
            'fetched_at' => now(),
        ]);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $file
     */
    private function imageAccessToken(array $raw, int $position, array $file): string
    {
        return implode('|', [
            'imagen',
            (string) ($raw['img_barcode'] ?? ''),
            (string) ($raw['img_estado'] ?? ''),
            (string) ($raw['img_numeracion'] ?? ''),
            (string) ($position + 1),
        ]);
    }

    /** @return array<string, mixed> */
    private function publicRow(BsisaVehicle $vehicle): array
    {
        return [
            'row_token' => (string) $vehicle->id,
            'barcode' => $vehicle->barcode,
            'placa' => $vehicle->placa,
            'copia_placa' => $vehicle->copia_placa,
            'marca' => $vehicle->marca,
            'lugar_registro' => $vehicle->lugar_registro,
            'fecha_registro' => $vehicle->fecha_registro?->format('d/m/Y'),
            'mensaje' => $vehicle->mensaje,
        ];
    }

    /** @return array<string, mixed> */
    private function publicFile(BsisaFile $file): array
    {
        /** @var BsisaFileBlob $blob */
        $blob = $file->blob;

        return [
            'file_id' => $file->id,
            'file_name' => $file->file_name,
            'content_type' => $blob->content_type,
            'byte_size' => $blob->byte_size,
        ];
    }

    private function userCanAccessVehicle(int $telegramUserId, int $vehicleId): bool
    {
        return BsisaQueryResult::query()
            ->where('bsisa_vehicle_id', $vehicleId)
            ->whereHas('bsisaQuery', function ($query) use ($telegramUserId): void {
                $query->where('telegram_user_id', $telegramUserId);
            })
            ->exists();
    }

    private function latestQueryIdForVehicle(int $vehicleId, int $telegramUserId): ?int
    {
        $result = BsisaQueryResult::query()
            ->with('bsisaQuery')
            ->where('bsisa_vehicle_id', $vehicleId)
            ->whereHas('bsisaQuery', function ($query) use ($telegramUserId): void {
                $query->where('telegram_user_id', $telegramUserId);
            })
            ->latest('id')
            ->first();

        return $result?->bsisa_query_id;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function parseDate(mixed $value): ?string
    {
        $value = $this->nullableString($value);

        if ($value === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!d/m/Y', $value)?->format('Y-m-d');
        } catch (InvalidFormatException) {
            return null;
        }
    }

    private function parseConsumptionDateTime(mixed $value): ?string
    {
        $value = $this->nullableString($value);

        if ($value === null) {
            return null;
        }

        foreach (['!Y/m/d H:i', '!d/m/Y H:i', '!Y-m-d H:i:s'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $value);

                if ($parsed !== false) {
                    return $parsed->format('Y-m-d H:i:s');
                }
            } catch (InvalidFormatException) {
                continue;
            }
        }

        return null;
    }
}
