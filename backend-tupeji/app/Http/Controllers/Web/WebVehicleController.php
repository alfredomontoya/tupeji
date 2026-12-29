<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\TextNormalizer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class WebVehicleController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $perPage = $this->resolvePerPage($request);

        $tokens = TextNormalizer::tokenize($q);
        $exact = mb_strtoupper(TextNormalizer::normalize($q));

        $query = Vehicle::query()
            ->select([
                'id',
                'placa',
                'nro_poliza',
                'clase',
                'marca',
                'tipo',
                'anio',
                'modelo',
                'color',
                'servicio',
                'propietario_ci',
                'propietario_nombre',
                'estado_poliza',
                'fecha_vencimiento',
                'updated_at',
            ])
            ->when($tokens !== [] || $exact !== '', function (Builder $builder) use ($tokens, $exact): void {
                $builder->where(function (Builder $inner) use ($tokens, $exact): void {
                    foreach ($tokens as $token) {
                        $inner->where('search_blob', 'like', '%'.addcslashes($token, '%_\\').'%');
                    }
                    // search_blob se trunca a 255 caracteres; la búsqueda exacta
                    // por placa/póliza usa los índices únicos de esas columnas.
                    if ($exact !== '') {
                        $inner->orWhere('placa', $exact)
                            ->orWhere('nro_poliza', $exact);
                    }
                });
            })
            ->latest('updated_at')
            ->latest('id');

        $vehicles = $query->paginate($perPage)->withQueryString();
        $total = $tokens === [] && $exact === ''
            ? $vehicles->total()
            : (clone $query)->toBase()->reorder()->count();

        $data = [
            'vehicles' => $vehicles,
            'q' => $q,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions(),
            'total' => $total,
        ];

        if ($request->ajax()) {
            return view('admin.partials.lists.vehiculos', $data);
        }

        return view('admin.vehicles.index', $data);
    }

    public function show(Vehicle $vehicle): View
    {
        return view('admin.vehicles.show', ['vehicle' => $vehicle]);
    }
}
