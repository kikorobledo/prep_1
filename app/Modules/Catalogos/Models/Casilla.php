<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Casilla (cat_casillas). Independiente de la elección (D-01): la elección
 * entra por cat_actas_esperadas (casilla × elección × tipo MR/RP).
 *
 * Tipos: B=Básica · C=Contigua · E=Extraordinaria · S=Especial ·
 * M=Mesa de escrutinio (sin sección) [DB-04].
 *
 * @property int $id
 * @property string $clave_casilla
 * @property int $entidad_id
 * @property int|null $distrito_id
 * @property int|null $municipio_id
 * @property int|null $seccion_id
 * @property int $id_casilla
 * @property string $tipo_casilla
 * @property int|null $ext_contigua
 * @property string|null $ubicacion urbana|no_urabana
 * @property int $lista_nominal
 * @property string $modalidad
 * @property string $estatus
 */
class Casilla extends Model
{
    public const TIPO_BASICA = 'B';

    public const TIPO_CONTIGUA = 'C';

    public const TIPO_EXTRAORDINARIA = 'E';

    public const TIPO_ESPECIAL = 'S';

    public const TIPO_MESA = 'M';

    protected $table = 'cat_casillas';

    public $timestamps = false;

    protected $fillable = [
        'clave_casilla', 'entidad_id', 'distrito_id', 'municipio_id', 'seccion_id',
        'id_casilla', 'tipo_casilla', 'ext_contigua', 'ubicacion', 'lista_nominal',
        'modalidad', 'estatus',
    ];

    protected function casts(): array
    {
        return [
            'lista_nominal' => 'integer',
        ];
    }

    /** @return BelongsTo<Entidad, $this> */
    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class, 'entidad_id');
    }

    /** @return BelongsTo<DistritoLocal, $this> */
    public function distrito(): BelongsTo
    {
        return $this->belongsTo(DistritoLocal::class, 'distrito_id');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    /** @return BelongsTo<Seccion, $this> */
    public function seccion(): BelongsTo
    {
        return $this->belongsTo(Seccion::class, 'seccion_id');
    }

    /** Casillas especiales: única sede procedente de actas RP (PTO/LEEME). */
    /**
     * @param  Builder<Casilla>  $query
     * @return Builder<Casilla>
     */
    public function scopeEspeciales(Builder $query): Builder
    {
        return $query->where('tipo_casilla', self::TIPO_ESPECIAL);
    }

    /** Mesas de escrutinio: sin sección ni ubicación (anticipado/extranjero/preventiva). */
    /**
     * @param  Builder<Casilla>  $query
     * @return Builder<Casilla>
     */
    public function scopeMesas(Builder $query): Builder
    {
        return $query->where('tipo_casilla', self::TIPO_MESA);
    }

    public function esMesa(): bool
    {
        return $this->tipo_casilla === self::TIPO_MESA;
    }

    public function esEspecial(): bool
    {
        return $this->tipo_casilla === self::TIPO_ESPECIAL;
    }
}
