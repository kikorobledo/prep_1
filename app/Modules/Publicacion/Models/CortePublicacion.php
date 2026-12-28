<?php

namespace App\Modules\Publicacion\Models;

use App\Modules\Catalogos\Models\Eleccion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Corte de publicación (pub_cortes_publicacion).
 *
 * Cada corte lleva fecha/hora, número, etiqueta (p. ej. 20270606_2200,
 * nomenclatura oficial 18.5), estado y hash de paquete. En jornada se generan
 * al menos 3 actualizaciones por hora (PTO); la última actualización y el
 * cierre se sujetan al acuerdo del Consejo General.
 *
 * @property int $id
 * @property int $election_id
 * @property int $numero_corte
 * @property string $etiqueta
 * @property Carbon $fecha_hora
 * @property string $estado generando|publicado|cerrado
 * @property string|null $hash_paquete
 */
class CortePublicacion extends Model
{
    public const ESTADO_GENERANDO = 'generando';

    public const ESTADO_PUBLICADO = 'publicado';

    public const ESTADO_CERRADO = 'cerrado';

    protected $table = 'pub_cortes_publicacion';

    public $timestamps = false;

    protected $fillable = ['election_id', 'numero_corte', 'etiqueta', 'fecha_hora', 'estado', 'hash_paquete'];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    /** @return BelongsTo<Eleccion, $this> */
    public function eleccion(): BelongsTo
    {
        return $this->belongsTo(Eleccion::class, 'election_id');
    }

    /** @return HasOne<ResumenCorte, $this> */
    public function resumen(): HasOne
    {
        return $this->hasOne(ResumenCorte::class, 'corte_id');
    }

    /** @return HasMany<ActaPublicada, $this> */
    public function actasPublicadas(): HasMany
    {
        return $this->hasMany(ActaPublicada::class, 'corte_id');
    }

    /** @return HasMany<ResultadoAgregado, $this> */
    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoAgregado::class, 'corte_id');
    }

    /** @return HasMany<ArchivoPublicado, $this> */
    public function archivos(): HasMany
    {
        return $this->hasMany(ArchivoPublicado::class, 'corte_id');
    }

    public function estaPublicado(): bool
    {
        return $this->estado === self::ESTADO_PUBLICADO;
    }
}
