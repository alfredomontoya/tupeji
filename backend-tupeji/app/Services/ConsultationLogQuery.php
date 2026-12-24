<?php

namespace App\Services;

use App\Models\ConsultationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class ConsultationLogQuery
{
    /**
     * @return array{logs: Collection<int, ConsultationLog>, desde: Carbon, hasta: Carbon, filtro: string, usuario: string}
     */
    public static function run(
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

        $query = ConsultationLog::query()
            ->when($usuario !== 'todos', function (Builder $q) use ($usuario): void {
                $q->where(function (Builder $sub) use ($usuario): void {
                    $sub->where('username', $usuario)
                        ->orWhereHas('user', function (Builder $userQuery) use ($usuario): void {
                            $userQuery->where('username', $usuario);
                        });
                });
            })
            ->whereBetween('fecha_hora', [$desde, $hasta])
            ->orderBy('fecha_hora')
            ->orderBy('id');

        return [
            'logs' => $query->get(),
            'desde' => $desde,
            'hasta' => $hasta,
            'filtro' => $filtro,
            'usuario' => $usuario,
        ];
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
