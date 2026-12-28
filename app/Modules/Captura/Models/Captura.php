<?php

namespace App\Modules\Captura\Models;

use App\Modules\Actas\Models\Acta;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Captura de acta (oltp_capturas) — captura redundante (PTO).
 *
 * Intentos 1, 2 y 3; los intentos 2 y 3 son SIEMPRE ciegas (no muestran
 * capturas previas ni repiten capturista). Reglas reforzadas por trigger en
 * BD (`oltp_capturas_reglas_*`) y por AsignacionService (Fase 2).
 *
 * @property int $id
 * @property int $acta_id
 * @property int $usuario_id
 * @property int $intento 1..3
 * @property bool $ciega
 * @property array<string, mixed> $datos votos normalizados {"votos":{opcion_id:n},"letra":{…},"numero":{…}}
 * @property string|null $observaciones
 * @property string $estado en_proceso|enviada|comparada|anulada
 * @property Carbon $fecha_hora
 */
class Captura extends Model
{
    protected $table = 'oltp_capturas';

    public $timestamps = false;

    protected $fillable = [
        'acta_id', 'usuario_id', 'intento', 'ciega',
        'datos', 'observaciones', 'estado', 'fecha_hora',
    ];

    protected function casts(): array
    {
        return [
            'intento' => 'integer',
            'ciega' => 'boolean',
            'datos' => 'array',
            'fecha_hora' => 'datetime',
        ];
    }

    /** @return BelongsTo<Acta, $this> */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function esCiega(): bool
    {
        return $this->intento >= 2;
    }
}
