<?php

namespace App\Modules\Publicacion\Models;

use App\Modules\Catalogos\Models\DistritoLocal;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\Municipio;
use App\Modules\Catalogos\Models\OpcionVoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resultado agregado por corte (pub_resultados_agregados).
 *
 * MR vs MR+RP en Diputaciones (CP-04): los agregados de distrito usan solo
 * actas MR; el resumen general de entidad sí muestra MR+RP (criterio Morelos
 * del LEEME). No se duplican votos entre tablas.
 *
 * Filas de control (opcion_id NULL): no_registradas, nulos y total,
 * identificadas por `tipo_control` (DEV-04).
 *
 * @property int $id
 * @property int $corte_id
 * @property int $election_id
 * @property string $nivel entidad|distrito|municipio|seccion|casilla
 * @property int|null $id_distrito
 * @property int|null $id_municipio
 * @property int|null $opcion_id
 * @property string|null $tipo_control no_registradas|nulos|total|null
 * @property int $votos
 * @property float|null $porcentaje truncado a 4 decimales (ABIERTO-03)
 * @property int $actas_contabilizadas
 * @property int|null $orden
 */
class ResultadoAgregado extends Model
{
    public const CONTROL_NO_REGISTRADAS = 'no_registradas';

    public const CONTROL_NULOS = 'nulos';

    public const CONTROL_TOTAL = 'total';

    protected $table = 'pub_resultados_agregados';

    public $timestamps = false;

    protected $fillable = [
        'corte_id', 'election_id', 'nivel', 'id_distrito', 'id_municipio',
        'opcion_id', 'tipo_control', 'votos', 'porcentaje',
        'actas_contabilizadas', 'orden',
    ];

    protected function casts(): array
    {
        return [
            'porcentaje' => 'float',
        ];
    }

    /** @return BelongsTo<CortePublicacion, $this> */
    public function corte(): BelongsTo
    {
        return $this->belongsTo(CortePublicacion::class, 'corte_id');
    }

    /** @return BelongsTo<Eleccion, $this> */
    public function eleccion(): BelongsTo
    {
        return $this->belongsTo(Eleccion::class, 'election_id');
    }

    /** @return BelongsTo<OpcionVoto, $this> */
    public function opcion(): BelongsTo
    {
        return $this->belongsTo(OpcionVoto::class, 'opcion_id');
    }

    /** @return BelongsTo<DistritoLocal, $this> */
    public function distrito(): BelongsTo
    {
        return $this->belongsTo(DistritoLocal::class, 'id_distrito');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'id_municipio');
    }

    public function esControl(): bool
    {
        return $this->opcion_id === null;
    }
}
