<?php

namespace App\Modules\Actas\Models;

use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Incidencia operativa de acta (oltp_incidencias, plan §2.2).
 *
 * Supuestos no regular en el acta: paquete no entregado, casilla no instalada,
 * paquete entregado sin bolsa/sobre, divergencia letra-número, cantidad solo en
 * letra o solo en número, imagen dañada u otra. Se trata conforme al Anexo 13
 * del RE, numeral 31.
 *
 * @property int $id
 * @property int|null $acta_id
 * @property string $tipo
 * @property string $descripcion
 * @property string|null $evidencia_ruta
 * @property string $estado abierta|en_proceso|resuelta
 * @property int|null $reportado_por
 * @property int|null $resuelta_por
 * @property Carbon $fecha_reporte
 * @property Carbon|null $fecha_resolucion
 */
class Incidencia extends Model
{
    public const ESTADO_ABIERTA = 'abierta';

    public const ESTADO_EN_PROCESO = 'en_proceso';

    public const ESTADO_RESUELTA = 'resuelta';

    public const TIPOS = [
        'paquete_no_entregado',
        'casilla_no_instalada',
        'paquete_sin_bolsa_o_sobre',
        'divergencia_letra_numero',
        'cantidad_solo_letra',
        'cantidad_solo_numero',
        'imagen_danada',
        'otra',
    ];

    protected $table = 'oltp_incidencias';

    public $timestamps = false;

    protected $fillable = [
        'acta_id', 'tipo', 'descripcion', 'evidencia_ruta',
        'estado', 'reportado_por', 'resuelta_por',
        'fecha_reporte', 'fecha_resolucion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_reporte' => 'datetime',
            'fecha_resolucion' => 'datetime',
        ];
    }

    /** @return BelongsTo<Acta, $this> */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function reportadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'reportado_por');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function resueltaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'resuelta_por');
    }
}
