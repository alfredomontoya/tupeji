<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\ConsultationLogQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;

class WebBitacoraController extends Controller
{
    public function index(Request $request): View
    {
        $usuario = $request->has('usuario')
            ? trim((string) $request->query('usuario', ''))
            : trim((string) (Auth::user()?->username ?? ''));
        $filtro = (string) $request->query('filtro', 'hoy');
        $fecha = trim((string) $request->query('fecha', ''));
        $fechaFin = trim((string) $request->query('fecha_fin', ''));

        if (! in_array($filtro, ['hoy', 'mes', 'fecha', 'rango'], true)) {
            $filtro = 'hoy';
        }

        $logs = collect();
        $desde = null;
        $hasta = null;
        $error = null;

        if ($usuario !== '') {
            try {
                $result = ConsultationLogQuery::run(
                    $usuario,
                    $filtro,
                    $fecha !== '' ? $fecha : null,
                    $fechaFin !== '' ? $fechaFin : null,
                );
                $logs = $result['logs'];
                $desde = $result['desde'];
                $hasta = $result['hasta'];
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return view('admin.bitacora.index', [
            'usuario' => $usuario,
            'filtro' => $filtro,
            'fecha' => $fecha,
            'fechaFin' => $fechaFin,
            'logs' => $logs,
            'desde' => $desde,
            'hasta' => $hasta,
            'error' => $error,
        ]);
    }
}
