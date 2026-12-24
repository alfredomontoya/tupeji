<?php

namespace App\Models;

use App\TextNormalizer;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'placa',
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
        'search_blob',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'numero_puertas' => 'integer',
            'fecha_vencimiento' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Vehicle $vehicle): void {
            $values = collect($vehicle->getAttributes())
                ->except(['id', 'search_blob', 'created_at', 'updated_at'])
                ->values()
                ->all();

            $blob = implode(' ', array_filter(
                array_map(
                    static fn (mixed $value): string => implode(' ', TextNormalizer::tokenize($value === null ? null : (string) $value)),
                    $values,
                ),
                static fn (string $value): bool => $value !== '',
            ));

            $vehicle->search_blob = mb_substr($blob, 0, 255);
        });
    }
}
