<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Elección (cat_elecciones): GUB | DIP_LOC | AYUN.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string $cargo
 * @property bool $incluye_rp solo Diputaciones locales
 * @property Carbon|null $fecha_jornada
 * @property bool $activa
 */
class Eleccion extends Model
{
    public const GUBERNATURA = 'GUB';

    public const DIPUTACIONES = 'DIP_LOC';

    public const AYUNTAMIENTOS = 'AYUN';

    protected $table = 'cat_elecciones';

    public $timestamps = false;

    protected $fillable = ['clave', 'nombre', 'cargo', 'incluye_rp', 'fecha_jornada', 'activa'];

    protected function casts(): array
    {
        return [
            'incluye_rp' => 'boolean',
            'fecha_jornada' => 'date',
            'activa' => 'boolean',
        ];
    }

    /** @return HasMany<ActaEsperada, $this> */
    public function actasEsperadas(): HasMany
    {
        return $this->hasMany(ActaEsperada::class, 'election_id');
    }

    /** @return HasMany<OpcionVoto, $this> */
    public function opcionesVoto(): HasMany
    {
        return $this->hasMany(OpcionVoto::class, 'election_id');
    }
}
