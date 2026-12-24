<?php

namespace App\Services;

use App\Models\Vehicle;
use App\TextNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class VehicleSearchService
{
    /** @var list<string> */
    private const STOP_WORDS = [
        'de', 'del', 'la', 'el', 'los', 'las', 'y', 'con',
        'color', 'marca', 'modelo', 'vehiculo', 'auto', 'carro',
        'placa', 'poliza', 'propietario', 'nombre', 'ci',
        'numero', 'nro', 'motor', 'chasis', 'clase', 'tipo', 'anio',
        'fabricacion', 'puertas', 'combustible', 'potencia', 'carga',
        'arrastre', 'procedencia', 'pais', 'radicatoria', 'servicio',
        'observaciones', 'dato', 'datos', 'bsisa', 'diprove',
    ];

    /**
     * @return array{query: string, tokens: list<string>, total: int, vehicles: Collection<int, Vehicle>|LengthAwarePaginator<int, Vehicle>, meta: array{page: int, per_page: int, last_page: int}|null}
     */
    public function search(string $query, ?int $page = null, ?int $perPage = null): array
    {
        $tokens = array_values(array_diff(TextNormalizer::tokenize($query), self::STOP_WORDS));

        if ($tokens === []) {
            return [
                'query' => $query,
                'tokens' => [],
                'total' => 0,
                'vehicles' => new Collection,
                'meta' => $perPage !== null ? [
                    'page' => max(1, $page ?? 1),
                    'per_page' => $perPage,
                    'last_page' => 1,
                ] : null,
            ];
        }

        $builder = Vehicle::query()->where(function (Builder $builder) use ($tokens): void {
            foreach ($tokens as $token) {
                $like = '%'.addcslashes($token, '%_\\').'%';
                $builder->where('search_blob', 'LIKE', $like);
            }
        })->orderBy('id');

        if ($perPage !== null) {
            $paginator = $builder->paginate($perPage, ['*'], 'page', max(1, $page ?? 1));

            return [
                'query' => $query,
                'tokens' => $tokens,
                'total' => $paginator->total(),
                'vehicles' => $paginator,
                'meta' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'last_page' => max(1, $paginator->lastPage()),
                ],
            ];
        }

        $vehicles = $builder->get();

        return [
            'query' => $query,
            'tokens' => $tokens,
            'total' => $vehicles->count(),
            'vehicles' => $vehicles,
            'meta' => null,
        ];
    }
}
