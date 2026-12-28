<?php

namespace Database\Seeders;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\Entidad;
use App\Modules\Catalogos\Models\MapeoEstadoExportacion;
use App\Modules\Catalogos\Models\Modalidad;
use App\Modules\Catalogos\Models\Partido;
use App\Modules\Catalogos\Models\TipoActa;
use App\Modules\Catalogos\Models\TipoCasilla;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Catálogos maestros del sistema (DDL v0.1 §8).
 *
 * Los catálogos territoriales oficiales (distritos 1..24, municipios 1..113
 * COMPLETO, secciones, casillas, actas esperadas y opciones de voto) se cargan
 * por ETL desde las fuentes oficiales del IEM/INE — NO desde los CSV de prueba
 * (RD-059/RD-063: datos reales solo en ambientes IEM).
 */
class CatalogosMaestrosSeeder extends Seeder
{
    public function run(): void
    {
        Entidad::query()->updateOrCreate(
            ['id' => 16],
            ['clave' => 'MIC', 'nombre' => 'Michoacán', 'abreviatura' => 'MIC'],
        );

        foreach ([
            ['clave' => 'B', 'nombre' => 'Básica'],
            ['clave' => 'C', 'nombre' => 'Contigua'],
            ['clave' => 'E', 'nombre' => 'Extraordinaria'],
            ['clave' => 'S', 'nombre' => 'Especial'],
            ['clave' => 'M', 'nombre' => 'Mesa de escrutinio (sin sección)'],
        ] as $tipo) {
            TipoCasilla::query()->updateOrCreate(['clave' => $tipo['clave']], $tipo);
        }

        foreach ([
            ['clave' => 'MR', 'nombre' => 'Mayoría relativa'],
            ['clave' => 'RP', 'nombre' => 'Representación proporcional'],
        ] as $tipo) {
            TipoActa::query()->updateOrCreate(['clave' => $tipo['clave']], $tipo);
        }

        // [ABIERTO-04] requiere_seccion/requiere_ubicacion provisionales según
        // LEEME/auditoría: mesas sin sección ni ubicación urbana-no urbana en
        // anticipado/extranjero/preventiva. Confirmar con catálogo oficial.
        foreach ([
            ['clave' => 'ordinaria', 'nombre' => 'Ordinaria', 'requiere_seccion' => true, 'requiere_ubicacion' => true, 'descripcion' => 'Casilla ordinaria.'],
            ['clave' => 'anticipado', 'nombre' => 'Voto anticipado', 'requiere_seccion' => false, 'requiere_ubicacion' => false, 'descripcion' => 'Mesas sin sección/ubicación (confirmar).'],
            ['clave' => 'extranjero', 'nombre' => 'Voto en el extranjero', 'requiere_seccion' => false, 'requiere_ubicacion' => false, 'descripcion' => 'Mesas sin sección/ubicación (confirmar).'],
            ['clave' => 'preventiva', 'nombre' => 'Voto prisión preventiva', 'requiere_seccion' => false, 'requiere_ubicacion' => false, 'descripcion' => 'Mesas sin sección/ubicación (confirmar).'],
        ] as $modalidad) {
            Modalidad::query()->updateOrCreate(['clave' => $modalidad['clave']], $modalidad);
        }

        $jornada = Carbon::parse('2027-06-06');

        foreach ([
            ['clave' => 'GUB', 'nombre' => 'Gubernatura 2027', 'cargo' => 'Gobernatura del Estado', 'incluye_rp' => false, 'fecha_jornada' => $jornada],
            ['clave' => 'DIP_LOC', 'nombre' => 'Diputaciones locales 2027', 'cargo' => 'Diputaciones locales (MR y RP)', 'incluye_rp' => true, 'fecha_jornada' => $jornada],
            ['clave' => 'AYUN', 'nombre' => 'Ayuntamientos 2027', 'cargo' => 'Presidencias municipales', 'incluye_rp' => false, 'fecha_jornada' => $jornada],
        ] as $eleccion) {
            Eleccion::query()->updateOrCreate(['clave' => $eleccion['clave']], $eleccion + ['activa' => true]);
        }

        foreach ([
            ['clave' => 'PAN', 'nombre' => 'Partido Acción Nacional'],
            ['clave' => 'PRI', 'nombre' => 'Partido Revolucionario Institucional'],
            ['clave' => 'PT', 'nombre' => 'Partido del Trabajo'],
            ['clave' => 'PVEM', 'nombre' => 'Partido Verde Ecologista de México'],
            ['clave' => 'PMC', 'nombre' => 'Partido del Centro Democrático'],
            ['clave' => 'MORENA', 'nombre' => 'Movimiento Regeneración Nacional'],
            ['clave' => 'PRDM', 'nombre' => 'Partido de la Revolución Democrática'],
            ['clave' => 'PAZ', 'nombre' => 'Partido Unidad Nacional'],
            ['clave' => 'SOMOS', 'nombre' => 'Sigamos Haciendo Historia'], // verificar denominación oficial al cargar el catálogo
        ] as $partido) {
            Partido::query()->updateOrCreate(['clave' => $partido['clave']], $partido);
        }

        // [ABIERTO-04] PROVISIONAL: valores conocidos por LEEME ('recibida',
        // 'capturada', 'pendiente'); el mapeo completo se confirma contra el
        // Formato 18.5 oficial.
        $mapeo = [
            'esperada' => ['pendiente', false],
            'acopiada' => ['recibida', true],
            'digitalizada' => ['recibida', true],
            'capturada_1' => ['capturada', true],
            'capturada_2' => ['capturada', true],
            'capturada_3' => ['capturada', true],
            'verificada' => ['capturada', true],
            'en_validacion' => ['capturada', true],
            'contabilizada' => ['capturada', true],
            'no_contabilizada' => ['capturada', true],
            'fuera_catalogo' => ['capturada', true],
            'inconsistencia' => ['pendiente', false],
            'publicada' => ['capturada', true],
            'empaquetada' => ['capturada', true],
            'archivada' => ['capturada', true],
        ];

        foreach ($mapeo as $estadoInterno => [$valorCsv, $visible]) {
            MapeoEstadoExportacion::query()->updateOrCreate(
                ['estado_interno' => $estadoInterno],
                ['valor_csv' => $valorCsv, 'visible_publicamente' => $visible],
            );
        }
    }
}
