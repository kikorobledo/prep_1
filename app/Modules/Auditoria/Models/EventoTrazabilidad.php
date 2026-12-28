<?php

namespace App\Modules\Auditoria\Models;

use App\Modules\Actas\Models\Acta;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Evento de la cadena de custodia electoral (tabla oltp_eventos_trazabilidad,
 * DER §4). Append-only (RD-006, plan §7): sustituye bitácoras separadas
 * (bitácora de acopio, movimientos CATD y empaquetado son filtros por `evento`).
 *
 * @property int $id
 * @property int|null $acta_id
 * @property int|null $imagen_id
 * @property string $evento
 * @property string $actor_tipo usuario|sistema
 * @property int|null $actor_id
 * @property Carbon $fecha_hora
 * @property array<string, mixed> $detalle
 * @property string|null $hash_evento
 */
class EventoTrazabilidad extends Model
{
    protected $table = 'oltp_eventos_trazabilidad';

    public $timestamps = false;

    protected $fillable = [
        'acta_id',
        'imagen_id',
        'evento',
        'actor_tipo',
        'actor_id',
        'fecha_hora',
        'detalle',
        'hash_evento',
    ];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'detalle' => 'array',
        ];
    }

    /** @return BelongsTo<Acta, $this> */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'actor_id')
            ->where('actor_tipo', 'usuario');
    }

    /** La cadena de custodia es de solo agregación: solo admiten INSERT (append-only). */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('oltp_eventos_trazabilidad es inmutable: no admite UPDATE (política de solo agregación).');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('oltp_eventos_trazabilidad es inmutable: no admite DELETE (política de solo agregación).');
    }
}
