<?php

namespace App\Modules\Captura\Models;

use App\Modules\Actas\Models\Acta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Comparación automática de capturas (oltp_comparaciones).
 *
 * Regla PTO: 1ª vs 2ª → si coinciden, concluye (verificada); si no, 3ª captura
 * (ciega); 2ª vs 3ª → si coinciden, concluye; si no, pasa a Validación.
 *
 * @property int $id
 * @property int $acta_id
 * @property int $captura_a_id
 * @property int $captura_b_id
 * @property string $resultado iguales|diferentes
 * @property array<string, mixed>|null $detalles campos que difieren (trazabilidad y validación)
 * @property Carbon $fecha_hora
 */
class Comparacion extends Model
{
    protected $table = 'oltp_comparaciones';

    public $timestamps = false;

    protected $fillable = ['acta_id', 'captura_a_id', 'captura_b_id', 'resultado', 'detalles', 'fecha_hora'];

    protected function casts(): array
    {
        return [
            'detalles' => 'array',
            'fecha_hora' => 'datetime',
        ];
    }

    /** @return BelongsTo<Acta, $this> */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }

    /** @return BelongsTo<Captura, $this> */
    public function capturaA(): BelongsTo
    {
        return $this->belongsTo(Captura::class, 'captura_a_id');
    }

    /** @return BelongsTo<Captura, $this> */
    public function capturaB(): BelongsTo
    {
        return $this->belongsTo(Captura::class, 'captura_b_id');
    }

    public function iguales(): bool
    {
        return $this->resultado === 'iguales';
    }
}
