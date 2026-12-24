<?php

namespace App\Models;

use Database\Factories\BsisaConsumptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BsisaConsumption extends Model
{
    /** @use HasFactory<BsisaConsumptionFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'bsisa_consumption_query_id',
        'position',
        'eeess',
        'nit_estacion',
        'departamento',
        'producto',
        'razon_social',
        'nit_consumidor',
        'factura',
        'nro_autorizacion',
        'codigo_control',
        'cantidad',
        'monto_bs',
        'fecha_venta',
        'placa',
        'raw_snapshot',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'fecha_venta' => 'datetime:Y-m-d H:i:s',
            'raw_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<BsisaConsumptionQuery, $this> */
    public function bsisaConsumptionQuery(): BelongsTo
    {
        return $this->belongsTo(BsisaConsumptionQuery::class);
    }
}
