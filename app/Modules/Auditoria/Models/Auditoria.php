<?php

namespace App\Modules\Auditoria\Models;

use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Bitácora de auditoría de sistema (tabla seg_auditoria, DER §3).
 *
 * INMUTABLE (RD-006/RD-071, D-07, CP-10): la inmutabilidad se aplica en dos
 * niveles — guard en el modelo (excepción temprana y clara) y trigger de BD
 * (`seg_auditoria_no_update` / `seg_auditoria_no_delete`) como última línea.
 * Distinguida de EventoTrazabilidad: esta audita el sistema; la otra certifica
 * la cadena de custodia electoral.
 *
 * @property int $id
 * @property int|null $usuario_id
 * @property string $accion
 * @property string|null $esquema_tabla
 * @property int|null $registro_id
 * @property array<string, mixed>|null $datos_antes
 * @property array<string, mixed>|null $datos_despues
 * @property string|null $ip
 * @property Carbon $fecha_hora
 */
class Auditoria extends Model
{
    protected $table = 'seg_auditoria';

    public $timestamps = false;

    protected $fillable = [
        'usuario_id',
        'accion',
        'esquema_tabla',
        'registro_id',
        'datos_antes',
        'datos_despues',
        'ip',
        'fecha_hora',
    ];

    protected function casts(): array
    {
        return [
            'datos_antes' => 'array',
            'datos_despues' => 'array',
            'fecha_hora' => 'datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** La bitácora es de solo agregación: solo admiten INSERT (append-only). */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('seg_auditoria es inmutable: no admite UPDATE (política de solo agregación).');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('seg_auditoria es inmutable: no admite DELETE (política de solo agregación).');
    }
}
