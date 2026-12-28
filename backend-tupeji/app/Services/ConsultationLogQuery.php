<?php

namespace App\Services;

use App\Models\ConsultationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class ConsultationLogQuery
{
    /** Límite de seguridad para respuestas sin paginación del API del bot. */
    private const MAX_API_ROWS = 500;

    /**
     * @return array{logs: Collection<int, ConsultationLog>, desde: Carbon, hasta: Carbon, filtro: string, usuario: string}
     */
    public static function run(
        string $usuario,
        string $filtro = 'hoy',
        ?string $fecha = null,
        ?string $fechaFin = null,
    ): array {
        [$query, $desde, $hasta, $filtro, $usuario] = self::builder($usuario, $filtro, $fecha, $fechaFin);

        return [
            'logs' => $query->limit(self::MAX_API_ROWS)->get(),
            'desde' => $desde,
            'hasta' => $hasta,
            'filtro' => $filtro,
            'usuario' => $usuario,
        ];
    }

    /**
     * @return array{0: Builder<ConsultationLog>, 1: Carbon, 2: Carbon, 3: string, 4: string}
     */
    public static function builder(
        string $usuario,
        string $filtro = 'hoy',
        ?string $fecha = null,
        ?string $fechaFin = null,
    ): array {
        $desde = now()->startOfDay();
        $hasta = now()->endOfDay();

        if ($filtro === 'mes') {
            $desde = now()->startOfMonth();
            $hasta = now()->endOfMonth();
        } elseif ($filtro === 'fecha' && $fecha !== null) {
            $desde = self::parseDay($fecha)->startOfDay();
            $hasta = self::parseDay($fecha)->endOfDay();
        } elseif ($filtro === 'rango' && $fecha !== null && $fechaFin !== null) {
            $inicio = self::parseDay($fecha)->startOfDay();
            $fin = self::parseDay($fechaFin)->startOfDay();
            $desde = $inicio->lessThanOrEqualTo($fin) ? $inicio : $fin;
            $hasta = ($inicio->lessThanOrEqualTo($fin) ? $fin : $inicio)->endOfDay();
        }

        $usuario = trim($usuario);
        $aliases = self::aliasesFor($usuario);

        $query = ConsultationLog::query()
            ->with(['user:id,username'])
            ->when($usuario !== '' && mb_strtolower($usuario) !== 'todos', function (Builder $q) use ($aliases): void {
                $q->where(function (Builder $sub) use ($aliases): void {
                    $sub->whereIn('username', $aliases)
                        ->orWhereHas('user', function (Builder $userQuery) use ($aliases): void {
                            $userQuery->whereIn('username', $aliases);
                        });
                });
            })
            ->whereBetween('fecha_hora', [$desde, $hasta])
            ->latest('fecha_hora')
            ->latest('id');

        return [$query, $desde, $hasta, $filtro, $usuario];
    }

    /**
     * @return list<string>
     */
    private static function aliasesFor(string $usuario): array
    {
        $aliases = [$usuario];
        $lower = mb_strtolower($usuario);

        if ($lower === 'publico' || $lower === 'público') {
            $aliases[] = 'publico';
            $aliases[] = 'público';
        }

        return array_values(array_unique($aliases));
    }

    public static function parseDay(string $value): Carbon
    {
        $parsed = Carbon::createFromFormat('!d/m/y', trim($value));

        if ($parsed === false || $parsed->format('d/m/y') !== trim($value)) {
            throw new \InvalidArgumentException('Formato de fecha inválido, use dd/mm/yy');
        }

        return $parsed;
    }
}
