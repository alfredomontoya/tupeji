<?php

namespace Database\Seeders;

use App\Models\Vehicle;
use Illuminate\Database\Seeder;

class VehicleSeeder extends Seeder
{
    /**
     * 10 vehículos de prueba con nombres acentuados para validar
     * la búsqueda insensible a mayúsculas y acentos.
     */
    public function run(): void
    {
        $vehicles = [
            [
                'placa' => '1234-ABC',
                'nro_poliza' => 'POL-100001',
                'propietario_ci' => '1234567-LP',
                'propietario_nombre' => 'José Pérez',
                'marca' => 'Toyota',
                'modelo' => 'Corolla',
                'anio' => 2020,
                'color' => 'Rojo',
                'estado_poliza' => 'vigente',
                'aseguradora' => 'Seguros Atlántico',
                'fecha_vencimiento' => '2027-05-15',
            ],
            [
                'placa' => '5678-XYZ',
                'nro_poliza' => 'POL-100002',
                'propietario_ci' => '7654321-LP',
                'propietario_nombre' => 'María López',
                'marca' => 'Honda',
                'modelo' => 'Civic',
                'anio' => 2019,
                'color' => 'Rojo',
                'estado_poliza' => 'vigente',
                'aseguradora' => 'Aseguradora Nacional',
                'fecha_vencimiento' => '2026-12-01',
            ],
            [
                'placa' => '9012-DEF',
                'nro_poliza' => 'POL-100003',
                'propietario_ci' => '1122334-LP',
                'propietario_nombre' => 'Carlos Ramírez',
                'marca' => 'Ford',
                'modelo' => 'F-150',
                'anio' => 2021,
                'color' => 'Negro',
                'estado_poliza' => 'vencida',
                'aseguradora' => 'Protege Solidaria',
                'fecha_vencimiento' => '2025-03-10',
            ],
            [
                'placa' => '3456-GHI',
                'nro_poliza' => 'POL-100004',
                'propietario_ci' => '2233445-LP',
                'propietario_nombre' => 'Ana María García',
                'marca' => 'Nissan',
                'modelo' => 'Sentra',
                'anio' => 2018,
                'color' => 'Blanco',
                'estado_poliza' => 'vigente',
                'aseguradora' => 'Seguros Atlántico',
                'fecha_vencimiento' => '2027-01-20',
            ],
            [
                'placa' => '7890-JKL',
                'nro_poliza' => 'POL-100005',
                'propietario_ci' => '3344556-LP',
                'propietario_nombre' => 'Luis Fernando Martínez',
                'marca' => 'Chevrolet',
                'modelo' => 'Aveo',
                'anio' => 2017,
                'color' => 'Gris',
                'estado_poliza' => 'suspendida',
                'aseguradora' => 'Aseguradora Nacional',
                'fecha_vencimiento' => '2026-07-07',
            ],
            [
                'placa' => '2468-MNO',
                'nro_poliza' => 'POL-100006',
                'propietario_ci' => '4455667-LP',
                'propietario_nombre' => 'Rosa María Cruz',
                'marca' => 'Mazda',
                'modelo' => 'CX-5',
                'anio' => 2022,
                'color' => 'Plateado',
                'estado_poliza' => 'vigente',
                'aseguradora' => 'Protege Solidaria',
                'fecha_vencimiento' => '2028-02-28',
            ],
            [
                'placa' => '1357-PQR',
                'nro_poliza' => 'POL-100007',
                'propietario_ci' => '5566778-LP',
                'propietario_nombre' => 'Pedro José Morales',
                'marca' => 'Toyota',
                'modelo' => 'Hilux',
                'anio' => 2016,
                'color' => 'Verde',
                'estado_poliza' => 'vencida',
                'aseguradora' => 'Seguros Atlántico',
                'fecha_vencimiento' => '2025-09-09',
            ],
            [
                'placa' => '8642-STU',
                'nro_poliza' => 'POL-100008',
                'propietario_ci' => '6677889-LP',
                'propietario_nombre' => 'Lucía María Torres',
                'marca' => 'Honda',
                'modelo' => 'CR-V',
                'anio' => 2023,
                'color' => 'Negro',
                'estado_poliza' => 'vigente',
                'aseguradora' => 'Aseguradora Nacional',
                'fecha_vencimiento' => '2027-11-30',
            ],
            [
                'placa' => '1111-VWX',
                'nro_poliza' => 'POL-100009',
                'propietario_ci' => '7788990-LP',
                'propietario_nombre' => 'Jorge Alberto Ruiz',
                'marca' => 'Ford',
                'modelo' => 'Focus',
                'anio' => 2015,
                'color' => 'Azul',
                'estado_poliza' => 'suspendida',
                'aseguradora' => 'Protege Solidaria',
                'fecha_vencimiento' => '2026-04-04',
            ],
            [
                'placa' => '847EAY',
                'nro_poliza' => '18378095',
                'clase' => 'VAGONETA',
                'marca' => 'SUZUKI',
                'tipo' => 'SIDEKICK',
                'anio' => 1994,
                'modelo' => '1994',
                'numero_motor' => 'G16R167772',
                'numero_chasis' => '2S3TE02V2R6411297',
                'cilindrada' => '1600',
                'traccion' => '(SIMPLE)',
                'numero_puertas' => 5,
                'color' => 'GUINDO',
                'combustible' => 'GASOLINA',
                'propietario_ci' => 'CI 3268561 SC',
                'propietario_nombre' => 'HENRRIED ALVINA MORO ARTEAGA',
                'procedencia' => 'ESTADOS UNIDOS',
                'pais' => 'ESTADOS UNIDOS',
                'radicatoria' => 'SANTA CRUZ DE LA SIERRA',
                'servicio' => 'PARTICULAR',
                'observaciones' => 'No existen observaciones para el vehículo al 19/11/2026 10:06:30',
                'estado_poliza' => 'vigente',
                'aseguradora' => 'Aseguradora Nacional',
                'fecha_vencimiento' => '2027-10-15',
            ],
        ];

        foreach ($vehicles as $index => $vehicle) {
            Vehicle::query()->create(array_merge($this->defaults($index), $vehicle));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function defaults(int $index): array
    {
        return [
            'clase' => 'Automóvil',
            'tipo' => 'Sedán',
            'numero_motor' => sprintf('MTR%06d', $index + 1),
            'numero_chasis' => sprintf('CHS%013d', $index + 1),
            'cilindrada' => '1600',
            'traccion' => '(SIMPLE)',
            'numero_puertas' => 4,
            'combustible' => 'GASOLINA',
            'procedencia' => 'BOLIVIA',
            'pais' => 'BOLIVIA',
            'radicatoria' => 'SANTA CRUZ DE LA SIERRA',
            'servicio' => 'PARTICULAR',
            'potencia' => null,
            'capacidad_carga_tn' => null,
            'capacidad_arrastre_tn' => null,
            'observaciones' => sprintf(
                'No existen observaciones para el vehículo al %s',
                now()->format('d/m/Y H:i:s'),
            ),
        ];
    }
}
