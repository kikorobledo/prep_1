<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Models\EventoTrazabilidad;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\DistritoLocal;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\OpcionVoto;
use App\Modules\Publicacion\Models\ActaPublicada;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResultadoAgregado;
use App\Modules\Publicacion\Models\ResumenCorte;
use App\Modules\Publicacion\Services\PublicacionService;
use App\Modules\Publicacion\Services\SnapshotService;
use App\Modules\Publicacion\Support\Porcentajes;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Pipeline de publicación (Fase 3, Gate 3):
 *  - corte: snapshots inmutables + transición a publicada + custodia;
 *  - agregados con regla CONTABILIZADA=1 (CP-08) y truncamiento (CP-06);
 *  - MR/RP sin duplicación en diputaciones (CP-04);
 *  - totales conciliables contra captura (CP-07).
 *
 * Datos 100% sintéticos (RD-059).
 */
class PublicacionCorteTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private PublicacionService $publicacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->publicacion = app(PublicacionService::class);
    }

    /**
     * @param  array<string, int>  $votos
     */
    private function capturaDe(Acta $acta, array $votos, int $noRegistradas = 0, int $nulos = 0): Captura
    {
        return Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $this->usuarioOperativo('capturista')->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => $votos, 'no_registradas' => $noRegistradas, 'nulos' => $nulos],
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);
    }

    public function test_porcentajes_se_truncan_no_redondean(): void
    {
        // 55/445 = 12.359550561…% → truncado 12.3595; redondeado sería 12.3596.
        $this->assertSame(12.3595, Porcentajes::porcentajeTruncado(55, 445));
        $this->assertSame(33.3333, Porcentajes::porcentajeTruncado(1, 3));
        $this->assertSame(11.7647, Porcentajes::porcentajeTruncado(100, 850));
        $this->assertSame(0.0, Porcentajes::porcentajeTruncado(5, 0));
    }

    public function test_corte_gub_publica_snapshots_agregados_y_resumen(): void
    {
        $eleccion = $this->eleccionDemo(Eleccion::GUBERNATURA);
        $opA = $this->opcionDemo(9001, 'entidad', $eleccion->id);
        $opB = $this->opcionDemo(9002, 'entidad', $eleccion->id);

        $casilla = $this->casillaDemo('16DEMO01B0001', 'B', 445);

        // Acta contabilizada: 55 votos (TOTAL_VOTOS_CALCULADO = 55).
        $actaA = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $this->actaEsperadaDemo($casilla));
        $actaA->update(['contabilizada' => true]);
        $this->capturaDe($actaA, [(string) $opA->id => 55, (string) $opB->id => 0]);

        // Acta NO contabilizada: se publica pero NO suma (999 no debe aparecer).
        $actaB = $this->actaEnEstado(Acta::ESTADO_NO_CONTABILIZADA, $this->actaEsperadaDemo($casilla));
        $actaB->update(['contabilizada' => false, 'motivo_no_contabilizacion' => 'excede_lista_nominal']);
        $this->capturaDe($actaB, [(string) $opA->id => 999]);

        // Acta fuera de catálogo: se publica con tratamiento separado, no suma.
        $actaC = Acta::query()->create([
            'election_id' => $eleccion->id,
            'acta_esperada_id' => null,
            'casilla_id' => null,
            'tipo_acta' => Acta::TIPO_MR,
            'clave_acta' => 'DEMO-FUERA-0001',
            'estado' => Acta::ESTADO_FUERA_CATALOGO,
            'origen' => 'CATD',
            'fecha_acopio' => now(),
        ]);

        $corte = $this->publicacion->ejecutarCorte($eleccion);

        // ---- Corte publicado con hash de paquete.
        $this->assertSame(CortePublicacion::ESTADO_PUBLICADO, $corte->estado);
        $this->assertSame(1, $corte->numero_corte);
        $this->assertSame(64, strlen((string) $corte->hash_paquete));
        $this->assertSame(now()->format('Ymd_Hi'), $corte->etiqueta);

        // ---- Las 3 candidatas se publicaron (snapshot + estado + fecha).
        $this->assertSame(3, ActaPublicada::query()->where('corte_id', $corte->id)->count());

        foreach ([$actaA, $actaB, $actaC] as $acta) {
            $fresh = $acta->fresh();
            $this->assertSame(Acta::ESTADO_PUBLICADA, $fresh->estado);
            $this->assertNotNull($fresh->fecha_publicacion);
        }

        // ---- Custodia: evento `publicacion` por acta.
        $this->assertSame(3, EventoTrazabilidad::query()->where('evento', 'publicacion')->count());

        // ---- Snapshots con regla CONTABILIZADA y hash verificable.
        $snapA = ActaPublicada::query()->where('acta_id', $actaA->id)->firstOrFail();
        $snapB = ActaPublicada::query()->where('acta_id', $actaB->id)->firstOrFail();
        $snapC = ActaPublicada::query()->where('acta_id', $actaC->id)->firstOrFail();

        $this->assertSame(1, $snapA->datos_snapshot['CONTABILIZADA']);
        $this->assertSame(55, $snapA->datos_snapshot['TOTAL_VOTOS_CALCULADO']);
        $this->assertSame(0, $snapB->datos_snapshot['CONTABILIZADA']);
        $this->assertSame(0, $snapC->datos_snapshot['CONTABILIZADA']);
        $this->assertTrue($snapC->datos_snapshot['FUERA_DE_CATALOGO']);
        $this->assertTrue($snapA->datos_snapshot['SIMULADO']); // marca de datos de prueba

        $snapshots = app(SnapshotService::class);
        $this->assertSame($snapA->hash_snapshot, $snapshots->hashDe($snapA->datos_snapshot));
        $this->assertSame($snapB->hash_snapshot, $snapshots->hashDe($snapB->datos_snapshot));
        $this->assertSame($snapC->hash_snapshot, $snapshots->hashDe($snapC->datos_snapshot));

        // ---- Resumen: solo la contabilizada suma (CP-07/CP-08).
        $resumen = ResumenCorte::query()->where('corte_id', $corte->id)->firstOrFail();

        $this->assertSame(1, $resumen->actas_esperadas);
        $this->assertSame(2, $resumen->actas_registradas);
        $this->assertSame(1, $resumen->actas_fuera_catalogo);
        $this->assertSame(2, $resumen->actas_capturadas);
        $this->assertSame(1, $resumen->actas_contabilizadas);
        $this->assertSame(1, $resumen->actas_no_contabilizadas);
        $this->assertSame(445, $resumen->lista_nominal_actas_contabilizadas);
        $this->assertSame(55, $resumen->total_votos_mr);
        $this->assertSame(0, $resumen->total_votos_rp);
        $this->assertSame(55, $resumen->total_votos_c_cs);
        $this->assertSame(55, $resumen->total_votos_s_cs);

        // 55/445 → 12.3595% TRUNCADO (redondear daría 12.3596): CP-06/ABIERTO-03.
        $this->assertEqualsWithDelta(12.3595, $resumen->porcentaje_participacion, 1e-9);

        // ---- Agregados de entidad: solo votos de la contabilizada.
        $filaA = ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->where('nivel', 'entidad')
            ->where('opcion_id', $opA->id)
            ->firstOrFail();

        $this->assertSame(55, $filaA->votos);
        $this->assertEqualsWithDelta(100.0, (float) $filaA->porcentaje, 1e-9);
        $this->assertSame(1, $filaA->actas_contabilizadas);

        $total = ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->where('nivel', 'entidad')
            ->where('tipo_control', ResultadoAgregado::CONTROL_TOTAL)
            ->value('votos');

        $this->assertSame(55, (int) $total);

        // Los 999 de la acta no contabilizada NO pueden aparecer en agregados.
        $this->assertDatabaseMissing('pub_resultados_agregados', [
            'corte_id' => $corte->id,
            'votos' => 999,
        ]);
    }

    public function test_diputaciones_sepura_mr_y_rp_sin_duplicacion(): void
    {
        // CP-04: distrito = solo MR; entidad = MR+RP (criterio Morelos LEEME).
        $eleccion = $this->eleccionDemo(Eleccion::DIPUTACIONES);

        $this->entidadDemo();
        $distrito = DistritoLocal::query()->create([
            'entidad_id' => 16,
            'numero' => 1,
            'nombre' => '[SIMULADO] Distrito 01',
        ]);

        // ck_nivel_opinion: nivel 'distrito' exige id_distrito NOT NULL.
        $opDip = OpcionVoto::query()->create([
            'election_id' => $eleccion->id,
            'id_candidatura' => 9101,
            'id_distrito' => $distrito->id,
            'id_municipio' => null,
            'tipo' => 'partido',
            'nivel' => 'distrito',
            'nombre' => '[SIMULADO] Opción 9101',
        ]);

        $casillaEspecial = $this->casillaDemo('16DEMO01S0001', Casilla::TIPO_ESPECIAL, 200);
        $casillaEspecial->update(['distrito_id' => $distrito->id]);

        $esperadaMr = ActaEsperada::query()->create([
            'election_id' => $eleccion->id,
            'casilla_id' => $casillaEspecial->id,
            'tipo_acta' => Acta::TIPO_MR,
        ]);
        $esperadaRp = ActaEsperada::query()->create([
            'election_id' => $eleccion->id,
            'casilla_id' => $casillaEspecial->id,
            'tipo_acta' => Acta::TIPO_RP,
        ]);

        $actaMr = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $esperadaMr);
        $actaMr->update(['contabilizada' => true]);
        $this->capturaDe($actaMr, [(string) $opDip->id => 100]);

        $actaRp = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $esperadaRp);
        $actaRp->update(['contabilizada' => true]);
        $this->capturaDe($actaRp, [(string) $opDip->id => 30]);

        $corte = $this->publicacion->ejecutarCorte($eleccion);

        // ---- Nivel distrito: SOLO MR (100, no 130).
        $filaDistrito = ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->where('nivel', 'distrito')
            ->where('opcion_id', $opDip->id)
            ->firstOrFail();

        $this->assertSame(100, $filaDistrito->votos);
        $this->assertSame($distrito->id, $filaDistrito->id_distrito);

        $totalDistrito = (int) ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->where('nivel', 'distrito')
            ->where('tipo_control', ResultadoAgregado::CONTROL_TOTAL)
            ->value('votos');
        $this->assertSame(100, $totalDistrito);

        // ---- Nivel entidad: MR+RP (130).
        $filaEntidad = ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->where('nivel', 'entidad')
            ->where('opcion_id', $opDip->id)
            ->firstOrFail();

        $this->assertSame(130, $filaEntidad->votos);

        // ---- Sin duplicación: una fila por (nivel, opción, territorio).
        $duplicadas = ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->whereNotNull('opcion_id')
            ->selectRaw('nivel, opcion_id, id_distrito, COUNT(*) AS total')
            ->groupBy('nivel', 'opcion_id', 'id_distrito')
            ->having('total', '>', 1)
            ->count();

        $this->assertSame(0, $duplicadas);

        // ---- Resumen: MR/RP explícitos; S_CS excluye casillas especiales.
        $resumen = ResumenCorte::query()->where('corte_id', $corte->id)->firstOrFail();

        $this->assertSame(100, $resumen->total_votos_mr);
        $this->assertSame(30, $resumen->total_votos_rp);
        $this->assertSame(130, $resumen->total_votos_c_cs);
        // MR y RP son de la MISMA casilla especial: ambas excluidas de S_CS.
        $this->assertSame(0, $resumen->total_votos_s_cs);

        // Lista nominal contada UNA vez por casilla (MR+RP comparten casilla):
        // participación = 130/200 = 65%.
        $this->assertSame(200, $resumen->lista_nominal_actas_contabilizadas);
        $this->assertEqualsWithDelta(65.0, $resumen->porcentaje_participacion, 1e-9);
    }

    public function test_segundo_corte_incrementa_numero_y_no_republica(): void
    {
        $eleccion = $this->eleccionDemo(Eleccion::GUBERNATURA);
        $op = $this->opcionDemo(9001, 'entidad', $eleccion->id);
        $casilla = $this->casillaDemo();

        $acta = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $this->actaEsperadaDemo($casilla));
        $acta->update(['contabilizada' => true]);
        $this->capturaDe($acta, [(string) $op->id => 10]);

        $corte1 = $this->publicacion->ejecutarCorte($eleccion);
        $corte2 = $this->publicacion->ejecutarCorte($eleccion);

        $this->assertSame(1, $corte1->numero_corte);
        $this->assertSame(2, $corte2->numero_corte);

        // El acta ya publicada (fecha_publicacion) no se snapshottea de nuevo.
        $this->assertSame(1, ActaPublicada::query()->where('acta_id', $acta->id)->count());
        $this->assertSame(0, ActaPublicada::query()->where('corte_id', $corte2->id)->count());
    }
}
