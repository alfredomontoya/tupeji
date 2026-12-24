<?php

namespace App\Services;

use App\Models\Vehicle;
use App\RuatVehicleClient;

class RuatVehicleSyncService
{
    /** @var list<string> */
    private const VEHICLE_FIELDS = [
        'nro_poliza',
        'clase',
        'marca',
        'tipo',
        'anio',
        'modelo',
        'numero_motor',
        'numero_chasis',
        'cilindrada',
        'traccion',
        'numero_puertas',
        'color',
        'combustible',
        'potencia',
        'capacidad_carga_tn',
        'capacidad_arrastre_tn',
        'procedencia',
        'pais',
        'radicatoria',
        'servicio',
        'propietario_ci',
        'propietario_nombre',
        'observaciones',
        'estado_poliza',
        'aseguradora',
        'fecha_vencimiento',
    ];

    public function __construct(private readonly RuatVehicleClient $client) {}

    /**
     * Consulta RUAT y guarda/actualiza el vehículo en la BD local.
     *
     * @return array<string, mixed>
     */
    public function consultar(string $identificador, string $tipo = 'PTA'): array
    {
        $result = $this->client->search($identificador, $tipo);

        if (! $result['ok'] && ($result['code'] ?? null) === 'session_expired') {
            $renewal = $this->client->renewSession();

            if (! $renewal['ok']) {
                return [
                    'ok' => false,
                    'code' => $renewal['code'] ?? 'ruat_unavailable',
                    'message' => $renewal['message'] ?? 'No se pudo renovar la sesion RUAT',
                ];
            }

            $result = $this->client->search($identificador, $tipo);
        }

        if (! $result['ok']) {
            return $result;
        }

        /** @var array<string, mixed> $data */
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $sync = $this->persistSnapshot($data, $identificador);

        return [
            ...$result,
            'vehicle' => $sync['vehicle'],
            'created' => $sync['created'],
            'updated' => $sync['updated'],
        ];
    }

    /**
     * Persiste un snapshot RUAT ya normalizado.
     *
     * @param  array<string, mixed>  $data
     * @return array{vehicle: Vehicle, created: bool, updated: bool}
     */
    public function persistSnapshot(array $data, string $identificador): array
    {
        return $this->persist($data, $identificador);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{vehicle: Vehicle, created: bool, updated: bool}
     */
    private function persist(array $data, string $identificador): array
    {
        $placa = strtoupper(trim((string) ($data['placa'] ?? $identificador)));
        $vehicle = Vehicle::query()->firstOrNew(['placa' => $placa]);
        $created = ! $vehicle->exists;

        $attributes = [];

        foreach (self::VEHICLE_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];

            if (is_string($value)) {
                $value = trim($value);
            }

            if (($field === 'anio' || $field === 'numero_puertas') && is_numeric($value)) {
                $value = (int) $value;
            }

            $attributes[$field] = $value;
        }

        if ($created) {
            foreach (['nro_poliza', 'propietario_ci', 'propietario_nombre', 'marca', 'modelo', 'anio', 'color'] as $required) {
                if (! array_key_exists($required, $attributes)) {
                    $attributes[$required] = $required === 'anio' ? 0 : '';
                }
            }

            if ($attributes['nro_poliza'] === '') {
                $attributes['nro_poliza'] = 'SIN-POLIZA-'.$placa;
            }
        }

        $poliza = (string) ($attributes['nro_poliza'] ?? $vehicle->nro_poliza ?? '');

        if ($poliza !== '') {
            $owner = Vehicle::query()
                ->where('nro_poliza', $poliza)
                ->where('placa', '!=', $placa)
                ->first();

            if ($owner !== null) {
                $attributes['nro_poliza'] = $poliza.'-'.$placa;
            }
        }

        foreach ($attributes as $field => $value) {
            $vehicle->{$field} = $value;
        }

        $vehicle->save();

        return [
            'vehicle' => $vehicle,
            'created' => $created,
            'updated' => ! $created,
        ];
    }
}
