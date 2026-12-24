<?php

namespace App\Http\Resources;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehicle */
class VehicleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->resource;

        return [
            'placa' => $vehicle->placa,
            'nro_poliza' => $vehicle->nro_poliza,
            'clase' => $vehicle->clase,
            'marca' => $vehicle->marca,
            'tipo' => $vehicle->tipo,
            'anio' => $vehicle->anio,
            'modelo' => $vehicle->modelo,
            'numero_motor' => $vehicle->numero_motor,
            'numero_chasis' => $vehicle->numero_chasis,
            'cilindrada' => $vehicle->cilindrada,
            'traccion' => $vehicle->traccion,
            'numero_puertas' => $vehicle->numero_puertas,
            'color' => $vehicle->color,
            'combustible' => $vehicle->combustible,
            'potencia' => $vehicle->potencia,
            'capacidad_carga_tn' => $vehicle->capacidad_carga_tn,
            'capacidad_arrastre_tn' => $vehicle->capacidad_arrastre_tn,
            'procedencia' => $vehicle->procedencia,
            'pais' => $vehicle->pais,
            'radicatoria' => $vehicle->radicatoria,
            'servicio' => $vehicle->servicio,
            'propietario_ci' => $vehicle->propietario_ci,
            'propietario_nombre' => $vehicle->propietario_nombre,
            'observaciones' => $vehicle->observaciones,
            'estado_poliza' => $vehicle->estado_poliza,
            'aseguradora' => $vehicle->aseguradora,
            'fecha_vencimiento' => $vehicle->fecha_vencimiento?->toDateString(),
        ];
    }
}
