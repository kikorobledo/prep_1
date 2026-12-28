<?php

namespace App\Modules\Actas\Models;

use App\Modules\Auditoria\Models\EventoTrazabilidad;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Validacion\Models\Validacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Acta PREP (oltp_actas): unidad documental central del proceso.
 *
 * Máquina de estados (plan §4.4):
 *   esperada → acopiada → digitalizada → capturada_1/2/3 → verificada
 *   → (si discrepa) en_validacion → contabilizada / no_contabilizada /
 *   fuera_catalogo / inconsistencia → publicada → empaquetada / archivada.
 *
 * Reglas: no se retrocede desde `publicada`; toda transición queda auditada
 * (usuario, fecha, motivo); un acta no contabilizada se publica pero no suma
 * a agregados. El servicio de transiciones (ActaStateMachine) se implementa
 * en Fase 2; aquí viven el modelo, los estados y las consultas base.
 *
 * @property int $id
 * @property int $election_id
 * @property int|null $acta_esperada_id NULL => acta FUERA DE CATÁLOGO (D-03, CP-08)
 * @property int|null $casilla_id
 * @property array<string, mixed>|null $ubicacion_descriptiva
 * @property string $tipo_acta MR|RP
 * @property string $clave_acta
 * @property string $estado
 * @property string|null $origen CATD|Casilla|PREP_Casilla
 * @property Carbon|null $fecha_acopio
 * @property string|null $observaciones
 * @property bool|null $contabilizada NULL hasta validación
 * @property string|null $motivo_no_contabilizacion
 * @property string|null $cotejada SI|NO
 * @property Carbon|null $fecha_publicacion
 */
class Acta extends Model
{
    public const TIPO_MR = 'MR';

    public const TIPO_RP = 'RP';

    public const ESTADO_ESPERADA = 'esperada';

    public const ESTADO_ACOPIADA = 'acopiada';

    public const ESTADO_DIGITALIZADA = 'digitalizada';

    public const ESTADO_CAPTURADA_1 = 'capturada_1';

    public const ESTADO_CAPTURADA_2 = 'capturada_2';

    public const ESTADO_CAPTURADA_3 = 'capturada_3';

    public const ESTADO_VERIFICADA = 'verificada';

    public const ESTADO_EN_VALIDACION = 'en_validacion';

    public const ESTADO_CONTABILIZADA = 'contabilizada';

    public const ESTADO_NO_CONTABILIZADA = 'no_contabilizada';

    public const ESTADO_FUERA_CATALOGO = 'fuera_catalogo';

    public const ESTADO_INCONSISTENCIA = 'inconsistencia';

    public const ESTADO_PUBLICADA = 'publicada';

    public const ESTADO_EMPAQUETADA = 'empaquetada';

    public const ESTADO_ARCHIVADA = 'archivada';

    /** Estados que aportan (o no) a la votación publicada: regla CONTABILIZADA. */
    public const ESTADOS_POR_PUBLICAR = [
        self::ESTADO_CONTABILIZADA,
        self::ESTADO_NO_CONTABILIZADA,
        self::ESTADO_FUERA_CATALOGO,
    ];

    protected $table = 'oltp_actas';

    protected $fillable = [
        'election_id', 'acta_esperada_id', 'casilla_id', 'ubicacion_descriptiva',
        'tipo_acta', 'clave_acta', 'estado', 'origen', 'fecha_acopio',
        'observaciones', 'contabilizada', 'motivo_no_contabilizacion',
        'cotejada', 'fecha_publicacion',
    ];

    protected function casts(): array
    {
        return [
            'ubicacion_descriptiva' => 'array',
            'contabilizada' => 'boolean',
            'fecha_acopio' => 'datetime',
            'fecha_publicacion' => 'datetime',
        ];
    }

    /** @return BelongsTo<Eleccion, $this> */
    public function eleccion(): BelongsTo
    {
        return $this->belongsTo(Eleccion::class, 'election_id');
    }

    /** @return BelongsTo<ActaEsperada, $this> */
    public function actaEsperada(): BelongsTo
    {
        return $this->belongsTo(ActaEsperada::class, 'acta_esperada_id');
    }

    /** @return BelongsTo<Casilla, $this> */
    public function casilla(): BelongsTo
    {
        return $this->belongsTo(Casilla::class, 'casilla_id');
    }

    /** @return HasMany<ActaImagen, $this> */
    public function imagenes(): HasMany
    {
        return $this->hasMany(ActaImagen::class, 'acta_id');
    }

    /** @return HasMany<Captura, $this> */
    public function capturas(): HasMany
    {
        return $this->hasMany(Captura::class, 'acta_id');
    }

    /** @return HasMany<Validacion, $this> */
    public function validaciones(): HasMany
    {
        return $this->hasMany(Validacion::class, 'acta_id');
    }

    /** @return HasMany<EventoTrazabilidad, $this> */
    public function eventosTrazabilidad(): HasMany
    {
        return $this->hasMany(EventoTrazabilidad::class, 'acta_id');
    }

    /** @return HasMany<Incidencia, $this> */
    public function incidencias(): HasMany
    {
        return $this->hasMany(Incidencia::class, 'acta_id');
    }

    /** Acta fuera de catálogo (sin acta esperada): tratamiento separado (CP-08). */
    /**
     * @param  Builder<Acta>  $query
     * @return Builder<Acta>
     */
    public function scopeFueraDeCatalogo(Builder $query): Builder
    {
        return $query->whereNull('acta_esperada_id');
    }

    /** Candidateas al siguiente corte (vista oltp.v_actas_por_publicar). */
    /**
     * @param  Builder<Acta>  $query
     * @return Builder<Acta>
     */
    public function scopePorPublicar(Builder $query): Builder
    {
        return $query
            ->whereIn('estado', self::ESTADOS_POR_PUBLICAR)
            ->whereNull('fecha_publicacion');
    }

    public function esFueraDeCatalogo(): bool
    {
        return $this->acta_esperada_id === null;
    }

    public function estaPublicada(): bool
    {
        return in_array($this->estado, [
            self::ESTADO_PUBLICADA,
            self::ESTADO_EMPAQUETADA,
            self::ESTADO_ARCHIVADA,
        ], true);
    }
}
