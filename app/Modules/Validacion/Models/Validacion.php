<?php

namespace App\Modules\Validacion\Models;

use App\Modules\Actas\Models\Acta;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Validación de acta (oltp_validaciones): resolución de discrepancias remitidas
 * por captura/verificación mediante cotejo con el acta o su imagen.
 *
 * NO autoriza alterar el contenido del acta; tipifica y decide contabilización
 * (ContabilizacionService, Fase 2). La autorización excepcional la otorga la
 * Coordinación de Validación (coordinador_autorizacion_id).
 *
 * @property int $id
 * @property int $acta_id
 * @property int $validador_id
 * @property int|null $coordinador_autorizacion_id
 * @property string $tipificacion
 * @property string $decision contabilizada|no_contabilizada
 * @property string|null $resolucion
 * @property Carbon $fecha_hora
 */
class Validacion extends Model
{
    protected $table = 'oltp_validaciones';

    public $timestamps = false;

    protected $fillable = [
        'acta_id', 'validador_id', 'coordinador_autorizacion_id',
        'tipificacion', 'decision', 'resolucion', 'fecha_hora',
    ];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    /** @return BelongsTo<Acta, $this> */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function validador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'validador_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function coordinadorAutorizacion(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'coordinador_autorizacion_id');
    }
}
