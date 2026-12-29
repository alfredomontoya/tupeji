<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BotSetting;
use App\Models\ConsultationLog;
use App\Services\ConsultationLogQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use InvalidArgumentException;

class WebBitacoraController extends Controller
{
    public function index(Request $request): View
    {
        $usuario = $request->has('usuario')
            ? trim((string) $request->query('usuario', ''))
            : 'todos';
        $filtro = (string) $request->query('filtro', 'hoy');
        $fecha = trim((string) $request->query('fecha', ''));
        $fechaFin = trim((string) $request->query('fecha_fin', ''));
        $perPage = $this->resolvePerPage($request);

        if (! in_array($filtro, ['hoy', 'mes', 'fecha', 'rango'], true)) {
            $filtro = 'hoy';
        }

        if ($usuario === '') {
            $usuario = 'todos';
        }

        $logs = null;
        $desde = null;
        $hasta = null;
        $error = null;
        $resumen = ['total' => 0, 'ok' => 0, 'empty' => 0, 'error' => 0];

        try {
            [$query, $desde, $hasta] = ConsultationLogQuery::builder(
                $usuario,
                $filtro,
                $fecha !== '' ? $fecha : null,
                $fechaFin !== '' ? $fechaFin : null,
            );

            /** @var Collection<string, int> $conteos */
            $conteos = (clone $query)->toBase()
                ->reorder()
                ->selectRaw('estatus, COUNT(*) as total')
                ->groupBy('estatus')
                ->pluck('total', 'estatus');

            foreach (['ok', 'empty', 'error'] as $estatus) {
                $resumen[$estatus] = (int) ($conteos[$estatus] ?? 0);
            }
            $resumen['total'] = (int) $conteos->sum();

            /** @var LengthAwarePaginator $logs */
            $logs = $query
                ->select(['id', 'user_id', 'username', 'aplicacion', 'dato_consultado', 'comando', 'estatus', 'fecha_hora'])
                ->paginate($perPage)
                ->withQueryString();
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }

        $data = [
            'usuario' => $usuario,
            'filtro' => $filtro,
            'fecha' => $fecha,
            'fechaFin' => $fechaFin,
            'logs' => $logs,
            'desde' => $desde,
            'hasta' => $hasta,
            'error' => $error,
            'resumen' => $resumen,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions(),
        ];

        if ($request->ajax()) {
            return view('admin.partials.lists.bitacora', $data);
        }

        return view('admin.bitacora.index', $data + [
            'bitacoraActiva' => $this->bitacoraActiva(),
        ]);
    }

    public function show(ConsultationLog $log): View
    {
        $log->loadMissing('user');

        return view('admin.bitacora.show', ['log' => $log]);
    }

    private function bitacoraActiva(): bool
    {
        $raw = BotSetting::getValue('bot_runtime');
        $runtime = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($runtime) || empty($runtime['last_seen_at'])) {
            return false;
        }

        try {
            $lastSeen = Carbon::parse((string) $runtime['last_seen_at']);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $lastSeen->gt(now()->subSeconds(45))
            && (($runtime['log_enabled'] ?? true) !== false);
    }
}
