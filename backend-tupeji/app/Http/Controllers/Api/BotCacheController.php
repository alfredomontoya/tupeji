<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\BsisaConsumptionQuery;
use App\Models\BsisaQuery;
use App\Models\DiproveRecord;
use App\Models\TelegramLink;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response as Status;

class BotCacheController extends Controller
{
    public function ruat(Request $request): JsonResponse
    {
        $validated = $this->validatePlacaRequest($request);
        $auth = $this->authorizeLink($validated['telegram_user_id']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $placa = strtoupper(trim((string) $validated['identificador']));
        $vehicle = Vehicle::query()->whereRaw('UPPER(placa) = ?', [$placa])->latest('updated_at')->first();
        $fresh = $vehicle !== null && $this->isFresh($vehicle->updated_at, (int) config('services.bot_cache.ruat_hours', 12));

        return response()->json([
            'status' => 'ok',
            'source' => 'ruat',
            'hit' => $vehicle !== null,
            'fresh' => $fresh,
            'fetched_at' => $vehicle?->updated_at?->toISOString(),
            'identificador' => $placa,
            'tipo' => strtoupper((string) ($validated['tipo'] ?? 'PTA')),
            'total' => $vehicle === null ? 0 : 1,
            'data' => [],
            'campos' => [],
            'vehicle' => $vehicle ? new VehicleResource($vehicle) : null,
        ]);
    }

    public function bsisa(Request $request): JsonResponse
    {
        $validated = $this->validatePlacaRequest($request);
        $auth = $this->authorizeLink($validated['telegram_user_id']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $placa = strtoupper(trim((string) $validated['identificador']));
        $query = BsisaQuery::query()
            ->where('query', $placa)
            ->where('status', 'ok')
            ->latest('created_at')
            ->first();

        $rows = [];
        if ($query !== null) {
            $query->load(['results.vehicle']);
            foreach ($query->results as $result) {
                $vehicle = $result->vehicle;
                if ($vehicle === null) {
                    continue;
                }
                $rows[] = [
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
        }

        $fresh = $query !== null && $this->isFresh($query->created_at, (int) config('services.bot_cache.bsisa_hours', 24));

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa',
            'hit' => $query !== null,
            'fresh' => $fresh,
            'fetched_at' => $query?->created_at?->toISOString(),
            'identificador' => $placa,
            'query_id' => $query?->id,
            'total' => count($rows),
            'data' => $rows,
        ]);
    }

    public function diprove(Request $request): JsonResponse
    {
        $validated = $this->validatePlacaRequest($request);
        $auth = $this->authorizeLink($validated['telegram_user_id']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $placa = strtoupper(trim((string) $validated['identificador']));
        $record = DiproveRecord::query()->where('placa', $placa)->latest('fetched_at')->latest('id')->first();
        $fresh = $record !== null && $this->isFresh($record->fetched_at ?? $record->created_at, (int) config('services.bot_cache.diprove_hours', 24));

        return response()->json([
            'status' => 'ok',
            'source' => 'diprove',
            'hit' => $record !== null,
            'fresh' => $fresh,
            'fetched_at' => $record?->fetched_at?->toISOString(),
            'identificador' => $placa,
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
        ]);
    }

    public function consumo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'tipo_identificador' => ['nullable', 'string', 'max:20'],
            'modalidad' => ['nullable', 'string', 'max:30'],
            'fecha_desde' => ['nullable', 'date_format:d/m/Y'],
            'fecha_hasta' => ['nullable', 'date_format:d/m/Y'],
        ]);

        $auth = $this->authorizeLink((int) $validated['telegram_user_id']);
        if ($auth instanceof JsonResponse) {
            return $auth;
        }

        $identificador = strtoupper(trim((string) $validated['identificador']));
        $tipoIdentificador = mb_strtolower(trim((string) ($validated['tipo_identificador'] ?? 'placa')), 'UTF-8');
        $modalidad = mb_strtolower(trim((string) ($validated['modalidad'] ?? 'ultimos_12')), 'UTF-8');

        $queries = BsisaConsumptionQuery::query()
            ->where('query', $identificador)
            ->where('tipo_identificador', $tipoIdentificador)
            ->where('modalidad', $modalidad)
            ->where('status', 'ok');

        $fechaDesde = $validated['fecha_desde'] ?? null;
        if (is_string($fechaDesde) && $fechaDesde !== '') {
            $desde = Carbon::createFromFormat('!d/m/Y', $fechaDesde);
            if ($desde !== false) {
                $queries->whereDate('fecha_desde', $desde->toDateString());
            }
        }

        $fechaHasta = $validated['fecha_hasta'] ?? null;
        if (is_string($fechaHasta) && $fechaHasta !== '') {
            $hasta = Carbon::createFromFormat('!d/m/Y', $fechaHasta);
            if ($hasta !== false) {
                $queries->whereDate('fecha_hasta', $hasta->toDateString());
            }
        }

        $query = $queries->latest('created_at')->first();

        $rows = [];
        if ($query !== null) {
            $query->load('consumptions');
            foreach ($query->consumptions as $row) {
                $rows[] = [
                    'position' => $row->position,
                    'eeess' => $row->eeess,
                    'nit_estacion' => $row->nit_estacion,
                    'departamento' => $row->departamento,
                    'producto' => $row->producto,
                    'razon_social' => $row->razon_social,
                    'nit_consumidor' => $row->nit_consumidor,
                    'factura' => $row->factura,
                    'nro_autorizacion' => $row->nro_autorizacion,
                    'codigo_control' => $row->codigo_control,
                    'cantidad' => $row->cantidad,
                    'monto_bs' => $row->monto_bs,
                    'fecha_venta' => $row->fecha_venta?->format('d/m/Y H:i'),
                    'placa' => $row->placa,
                ];
            }
        }

        $fresh = $query !== null && $this->isFresh($query->created_at, (int) config('services.bot_cache.consumo_hours', 24));

        return response()->json([
            'status' => 'ok',
            'source' => 'bsisa_consumo',
            'hit' => $query !== null,
            'fresh' => $fresh,
            'fetched_at' => $query?->created_at?->toISOString(),
            'identificador' => $identificador,
            'tipo_identificador' => $tipoIdentificador,
            'modalidad' => $modalidad,
            'fecha_desde' => $validated['fecha_desde'] ?? null,
            'fecha_hasta' => $validated['fecha_hasta'] ?? null,
            'query_id' => $query?->id,
            'total' => count($rows),
            'data' => $rows,
        ]);
    }

    /** @return array<string, mixed> */
    private function validatePlacaRequest(Request $request): array
    {
        return $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'identificador' => ['required', 'string', 'max:30'],
            'tipo' => ['nullable', 'string', 'max:10'],
        ]);
    }

    private function authorizeLink(int $telegramUserId): TelegramLink|JsonResponse
    {
        $link = TelegramLink::query()->where('telegram_user_id', $telegramUserId)->first();

        if ($link === null || ! $link->isActiveForApprovedUser()) {
            return response()->json([
                'status' => 'error',
                'code' => 'not_linked',
                'message' => 'Usuario de Telegram no vinculado o no aprobado',
            ], Status::HTTP_FORBIDDEN);
        }

        $link->last_seen_at = now();
        $link->save();

        return $link;
    }

    private function isFresh(?Carbon $time, int $hours): bool
    {
        return $time !== null && $time->greaterThanOrEqualTo(now()->subHours(max(1, $hours)));
    }
}
