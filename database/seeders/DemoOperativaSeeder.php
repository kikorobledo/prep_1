<?php

namespace Database\Seeders;

use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\Entidad;
use App\Modules\Catalogos\Models\Municipio;
use App\Modules\Catalogos\Models\OpcionVoto;
use Illuminate\Database\Seeder;

/**
 * [SIMULADO] Datos sintéticos para demostrar el flujo operativo en
 * desarrollo/QA (Gate 2: "flujo de captura redundante demostrable end-to-end
 * con datos simulados").
 *
 * RD-059/RD-063: exclusivamente datos sintéticos; NUNCA cargar resultados
 * reales, datos de operadores o listas nominales en ambientes del tercero.
 * Los catálogos oficiales se cargan por ETL desde fuentes IEM/INE.
 *
 * Uso: php artisan db:seed --class=DemoOperativaSeeder
 */
class DemoOperativaSeeder extends Seeder
{
    public function run(): void
    {
        $entidad = Entidad::query()->firstOrFail(); // 16 = Michoacán (seed maestro)

        // Municipios sintéticos (901-903: fuera del rango oficial 1..113 y de
        // los fixtures 1..20, para no colisionar con catálogos reales).
        $municipios = collect();

        foreach ([901 => 'Municipio Simulado A', 902 => 'Municipio Simulado B', 903 => 'Municipio Simulado C'] as $numero => $nombre) {
            $municipios[$numero] = Municipio::query()->updateOrCreate(
                ['entidad_id' => $entidad->id, 'numero' => $numero],
                ['clave' => (string) $numero, 'nombre' => "[SIMULADO] {$nombre}"],
            );
        }

        // Casillas sintéticas: 2 básicas + 1 especial (para demo RP).
        $casillas = [];

        foreach ([
            ['clave' => '16DEMO01B0001', 'id' => 9001, 'tipo' => 'B', 'municipio' => 901, 'nominal' => 850],
            ['clave' => '16DEMO01B0002', 'id' => 9002, 'tipo' => 'B', 'municipio' => 901, 'nominal' => 920],
            ['clave' => '16DEMO02S0001', 'id' => 9003, 'tipo' => 'S', 'municipio' => 902, 'nominal' => 300],
        ] as $definicion) {
            $casillas[$definicion['clave']] = Casilla::query()->updateOrCreate(
                ['clave_casilla' => $definicion['clave']],
                [
                    'entidad_id' => $entidad->id,
                    'municipio_id' => $municipios[$definicion['municipio']]->id,
                    'distrito_id' => null,
                    'seccion_id' => null, // mesas de demo sin sección (permitido en modalidades especiales)
                    'id_casilla' => $definicion['id'],
                    'tipo_casilla' => $definicion['tipo'],
                    'ext_contigua' => null,
                    'ubicacion' => 'urbana', // casillas demo B/S (sin mesas)
                    'lista_nominal' => $definicion['nominal'],
                    'modalidad' => 'ordinaria',
                    'estatus' => 'activa',
                ],
            );
        }

        // Opciones de voto simuladas para Gubernatura (nivel entidad).
        $gub = Eleccion::query()->where('clave', Eleccion::GUBERNATURA)->firstOrFail();
        $dip = Eleccion::query()->where('clave', Eleccion::DIPUTACIONES)->firstOrFail();

        $opciones = [];

        foreach ([
            ['id_candidatura' => 9001, 'tipo' => 'partido', 'nombre' => '[SIMULADO] Opción A (partido)'],
            ['id_candidatura' => 9002, 'tipo' => 'partido', 'nombre' => '[SIMULADO] Opción B (partido)'],
            ['id_candidatura' => 9003, 'tipo' => 'coalicion', 'nombre' => '[SIMULADO] Coalición C'],
            ['id_candidatura' => 9004, 'tipo' => 'independiente', 'nombre' => '[SIMULADO] Persona Independiente D'],
        ] as $definicion) {
            $opciones[] = OpcionVoto::query()->updateOrCreate(
                [
                    'election_id' => $gub->id,
                    'id_candidatura' => $definicion['id_candidatura'],
                    'id_distrito' => null,
                    'id_municipio' => null,
                ],
                [
                    'tipo' => $definicion['tipo'],
                    'nivel' => 'entidad',
                    'nombre' => $definicion['nombre'],
                ],
            );
        }

        // Actas esperadas: GUB (MR) en las 3 casillas + DIP_LOC (MR y RP) en la
        // especial — la RP solo procede en casillas especiales (trigger).
        foreach ($casillas as $casilla) {
            ActaEsperada::query()->firstOrCreate(
                ['election_id' => $gub->id, 'casilla_id' => $casilla->id, 'tipo_acta' => 'MR'],
            );
        }

        $especial = $casillas['16DEMO02S0001'];

        ActaEsperada::query()->firstOrCreate(
            ['election_id' => $dip->id, 'casilla_id' => $especial->id, 'tipo_acta' => 'MR'],
        );
        ActaEsperada::query()->firstOrCreate(
            ['election_id' => $dip->id, 'casilla_id' => $especial->id, 'tipo_acta' => 'RP'],
        );

        $this->command?->warn(implode("\n", [
            '[SIMULADO] DemoOperativaSeeder: datos sintéticos para desarrollo/QA (RD-059).',
            '  3 casillas demo (2 básicas + 1 especial), 4 opciones GUB,',
            '  5 actas esperadas (3 GUB-MR, 1 DIP_LOC-MR, 1 DIP_LOC-RP).',
            '  Nunca usar en producción ni con datos reales.',
        ]));
    }
}
