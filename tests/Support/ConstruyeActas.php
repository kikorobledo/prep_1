<?php

namespace Tests\Support;

use App\Modules\Actas\Models\Acta;
use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\Entidad;
use App\Modules\Catalogos\Models\Municipio;
use App\Modules\Catalogos\Models\OpcionVoto;
use Illuminate\Support\Str;

/**
 * Construye el mínimo de catálogos y actas para pruebas del núcleo operativo.
 * Todos los datos son sintéticos (RD-059).
 */
trait ConstruyeActas
{
    protected function entidadDemo(): Entidad
    {
        return Entidad::query()->firstOrCreate(
            ['id' => 16],
            ['clave' => 'MIC', 'nombre' => 'Michoacán', 'abreviatura' => 'MIC'],
        );
    }

    protected function eleccionDemo(string $clave = Eleccion::GUBERNATURA): Eleccion
    {
        return Eleccion::query()->updateOrCreate(
            ['clave' => $clave],
            [
                'nombre' => 'Elección demo '.($clave === Eleccion::GUBERNATURA ? 'GUB' : $clave),
                'cargo' => 'Cargo demo',
                'incluye_rp' => $clave === Eleccion::DIPUTACIONES,
                'activa' => true,
            ],
        );
    }

    protected function municipioDemo(int $numero = 901): Municipio
    {
        return Municipio::query()->firstOrCreate(
            ['entidad_id' => 16, 'numero' => $numero],
            ['clave' => (string) $numero, 'nombre' => "[SIMULADO] Municipio {$numero}"],
        );
    }

    protected function casillaDemo(string $clave = '16DEMO01B0001', string $tipo = 'B', int $listaNominal = 850): Casilla
    {
        return Casilla::query()->updateOrCreate(
            ['clave_casilla' => $clave],
            [
                'entidad_id' => 16,
                'municipio_id' => $this->municipioDemo()->id,
                'id_casilla' => (int) substr($clave, -4),
                'tipo_casilla' => $tipo,
                'ubicacion' => $tipo === 'M' ? null : 'urbana',
                'lista_nominal' => $listaNominal,
                'modalidad' => 'ordinaria',
            ],
        );
    }

    protected function opcionDemo(int $idCandidatura = 9001, string $nivel = 'entidad', ?int $electionId = null): OpcionVoto
    {
        $electionId ??= $this->eleccionDemo()->id;

        return OpcionVoto::query()->firstOrCreate(
            [
                'election_id' => $electionId,
                'id_candidatura' => $idCandidatura,
                'id_distrito' => null,
                'id_municipio' => null,
            ],
            ['tipo' => 'partido', 'nivel' => $nivel, 'nombre' => "[SIMULADO] Opción {$idCandidatura}"],
        );
    }

    protected function actaEsperadaDemo(?Casilla $casilla = null, string $tipoActa = 'MR'): ActaEsperada
    {
        $casilla ??= $this->casillaDemo();

        return ActaEsperada::query()->firstOrCreate(
            [
                'election_id' => $this->eleccionDemo()->id,
                'casilla_id' => $casilla->id,
                'tipo_acta' => $tipoActa,
            ],
        );
    }

    /**
     * Acta directamente en el estado indicado (sin pasar por acopio/digitalización);
     * para pruebas de captura y contabilización.
     */
    protected function actaEnEstado(string $estado, ?ActaEsperada $esperada = null): Acta
    {
        $esperada ??= $this->actaEsperadaDemo();

        return Acta::query()->create([
            'election_id' => $esperada->election_id,
            'acta_esperada_id' => $esperada->id,
            'casilla_id' => $esperada->casilla_id,
            'tipo_acta' => $esperada->tipo_acta,
            'clave_acta' => 'DEMO-'.$esperada->id.'-'.$estado.'-'.Str::random(6),
            'estado' => $estado,
            'origen' => 'CATD',
            'fecha_acopio' => now(),
        ]);
    }
}
