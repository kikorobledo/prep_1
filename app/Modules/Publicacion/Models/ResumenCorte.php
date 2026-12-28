<?php

namespace App\Modules\Publicacion\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resumen de corte (pub_resumenes_corte): indicadores del resumen 18.5.
 *
 * [ABIERTO-02/DB-02] MR y RP en columnas explícitas; C_CS/S_CS se derivan para
 * compatibilidad 18.5 (D-05). Semántica provisional: C_CS = votos de actas
 * contabilizadas incluyendo especiales; S_CS = excluyendo especiales —
 * pendiente de ratificación por DEOE/Informática.
 *
 * [ABIERTO-03/H-06] Porcentajes con 4 decimales TRUNCADOS (no redondeo):
 * el truncamiento se aplica en el ETL de publicación (Porcentajes::truncar).
 *
 * @property int $corte_id
 * @property int $actas_esperadas
 * @property int $actas_registradas
 * @property int $actas_fuera_catalogo
 * @property int $actas_capturadas
 * @property float $porcentaje_capturadas
 * @property int $actas_contabilizadas
 * @property float $porcentaje_contabilizadas
 * @property int $actas_no_contabilizadas
 * @property int $lista_nominal_actas_contabilizadas
 * @property int $total_votos_mr
 * @property int $total_votos_rp
 * @property int $total_votos_c_cs
 * @property int $total_votos_s_cs
 * @property float $porcentaje_participacion
 */
class ResumenCorte extends Model
{
    protected $table = 'pub_resumenes_corte';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'corte_id', 'actas_esperadas', 'actas_registradas', 'actas_fuera_catalogo',
        'actas_capturadas', 'porcentaje_capturadas', 'actas_contabilizadas',
        'porcentaje_contabilizadas', 'actas_no_contabilizadas',
        'lista_nominal_actas_contabilizadas', 'total_votos_mr', 'total_votos_rp',
        'total_votos_c_cs', 'total_votos_s_cs', 'porcentaje_participacion',
    ];

    protected function casts(): array
    {
        return [
            'porcentaje_capturadas' => 'float',
            'porcentaje_contabilizadas' => 'float',
            'porcentaje_participacion' => 'float',
        ];
    }

    /** @return BelongsTo<CortePublicacion, $this> */
    public function corte(): BelongsTo
    {
        return $this->belongsTo(CortePublicacion::class, 'corte_id');
    }
}
