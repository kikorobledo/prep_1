<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\ActaPublicada;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Services\PublicacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Inmutabilidad de la publicación (CP-10, D-07):
 *  - pub_actas_publicadas y pub_archivos_publicados solo admiten INSERT;
 *  - doble enforcement: guard del modelo (LogicException) y trigger de BD
 *    (QueryException 45000) para escrituras crudas que bypassen Eloquent;
 *  - toda corrección exige un nuevo corte versionado.
 */
class SnapshotInmutableTest extends TestCase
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

    private function corteConDatos(): void
    {
        $eleccion = $this->eleccionDemo(Eleccion::GUBERNATURA);
        $op = $this->opcionDemo(9001, 'entidad', $eleccion->id);
        $casilla = $this->casillaDemo();

        $acta = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $this->actaEsperadaDemo($casilla));
        $acta->update(['contabilizada' => true]);

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $this->usuarioOperativo('capturista')->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => [(string) $op->id => 10], 'no_registradas' => 0, 'nulos' => 0],
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);

        $this->publicacion->ejecutarCorte($eleccion);
    }

    public function test_snapshot_de_acta_publicada_no_admite_update_del_modelo(): void
    {
        $this->corteConDatos();

        $publicada = ActaPublicada::query()->firstOrFail();
        $publicada->imagen_hash = str_repeat('0', 64);

        $this->expectException(LogicException::class);
        $publicada->save();
    }

    public function test_snapshot_de_acta_publicada_no_admite_delete_del_modelo(): void
    {
        $this->corteConDatos();

        $publicada = ActaPublicada::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $publicada->delete();
    }

    public function test_trigger_de_bd_bloquea_update_crudo_del_snapshot(): void
    {
        $this->corteConDatos();

        $id = (int) ActaPublicada::query()->value('id');

        $this->expectException(QueryException::class);
        DB::table('pub_actas_publicadas')->where('id', $id)->update(['hash_snapshot' => str_repeat('0', 64)]);
    }

    public function test_trigger_de_bd_bloquea_delete_crudo_del_snapshot(): void
    {
        $this->corteConDatos();

        $id = (int) ActaPublicada::query()->value('id');

        $this->expectException(QueryException::class);
        DB::table('pub_actas_publicadas')->where('id', $id)->delete();
    }

    public function test_archivo_publicado_no_admite_update_ni_delete(): void
    {
        $this->corteConDatos();

        $archivo = ArchivoPublicado::query()->firstOrFail();

        try {
            $archivo->nombre_oficial = 'otro.zip';
            $archivo->save();
            $this->fail('El modelo debería bloquear UPDATE (CP-11).');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $archivo->delete();
            $this->fail('El modelo debería bloquear DELETE (CP-11).');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $id = (int) $archivo->id;

        try {
            DB::table('pub_archivos_publicados')->where('id', $id)->update(['hash_sha256' => str_repeat('1', 64)]);
            $this->fail('El trigger debería bloquear UPDATE crudo (CP-11).');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::table('pub_archivos_publicados')->where('id', $id)->delete();
            $this->fail('El trigger debería bloquear DELETE crudo (CP-11).');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
