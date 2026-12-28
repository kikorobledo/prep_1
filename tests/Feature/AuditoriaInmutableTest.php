<?php

namespace Tests\Feature;

use App\Modules\Auditoria\Models\Auditoria;
use App\Modules\Auditoria\Models\EventoTrazabilidad;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * Inmutabilidad de bitácoras (RD-006/RD-071, D-07, CP-10):
 * seg_auditoria y oltp_eventos_trazabilidad son append-only.
 *
 * Doble enforcement: guard en el modelo (LogicException) y trigger de BD
 * (QueryException) como última línea ante escrituras crudas.
 */
class AuditoriaInmutableTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_auditoria_admite_alta(): void
    {
        $registro = Auditoria::query()->create([
            'accion' => 'login',
            'esquema_tabla' => null,
            'fecha_hora' => now(),
        ]);

        $this->assertDatabaseHas('seg_auditoria', ['id' => $registro->id, 'accion' => 'login']);
    }

    public function test_la_auditoria_rechaza_actualizacion_desde_el_modelo(): void
    {
        $registro = Auditoria::query()->create(['accion' => 'login', 'fecha_hora' => now()]);

        $this->expectException(LogicException::class);

        $registro->update(['accion' => 'logout']);
    }

    public function test_la_auditoria_rechaza_actualizacion_cruda_por_trigger(): void
    {
        $registro = Auditoria::query()->create(['accion' => 'login', 'fecha_hora' => now()]);

        $this->expectException(QueryException::class);

        DB::table('seg_auditoria')
            ->where('id', $registro->id)
            ->update(['accion' => 'modificado']);
    }

    public function test_la_auditoria_rechaza_borrado(): void
    {
        $registro = Auditoria::query()->create(['accion' => 'login', 'fecha_hora' => now()]);

        $this->expectException(QueryException::class);

        DB::table('seg_auditoria')->where('id', $registro->id)->delete();
    }

    public function test_la_cadena_de_custodia_es_append_only(): void
    {
        $evento = EventoTrazabilidad::query()->create([
            'evento' => 'recepcion_catd',
            'actor_tipo' => 'sistema',
            'fecha_hora' => now(),
            'detalle' => ['catd' => 'sintetico-01'],
        ]);

        $this->assertDatabaseHas('oltp_eventos_trazabilidad', ['id' => $evento->id]);

        $this->expectException(QueryException::class);

        DB::table('oltp_eventos_trazabilidad')
            ->where('id', $evento->id)
            ->update(['evento' => 'archivo']);
    }

    public function test_la_custodia_rechaza_actualizacion_desde_el_modelo(): void
    {
        $evento = EventoTrazabilidad::query()->create([
            'evento' => 'acopio',
            'actor_tipo' => 'sistema',
            'fecha_hora' => now(),
            'detalle' => [],
        ]);

        $this->expectException(LogicException::class);

        $evento->update(['evento' => 'archivo']);
    }
}
