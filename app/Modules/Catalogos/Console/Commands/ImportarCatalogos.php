<?php

namespace App\Modules\Catalogos\Console\Commands;

use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\DistritoLocal;
use App\Modules\Catalogos\Models\Entidad;
use App\Modules\Catalogos\Models\Municipio;
use App\Modules\Catalogos\Models\Seccion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Importador de catálogos territoriales desde CSV (Fase 1, plan §2.1).
 *
 * Uso:
 *   php artisan catalog:import municipios archivo.csv
 *   php artisan catalog:import casillas archivo.csv --entidad=16
 *
 * Validación en servidor (RD-011): toda fila se valida antes de escribir;
 * la importación es atómica (transacción: o entran todas las filas o ninguna)
 * y reversible (upsert por clave natural).
 *
 * Fuentes: catálogos OFICIALES del IEM/INE. Los CSV del prototipo son datos
 * de prueba y no deben cargarse en producción (RD-059/RD-063).
 */
class ImportarCatalogos extends Command
{
    protected $signature = 'catalog:import
                            {recurso : municipios|distritos|secciones|casillas}
                            {archivo : Ruta del archivo CSV (UTF-8, con encabezado)}
                            {--entidad=16 : ID de la entidad federativa (16 = Michoacán)}
                            {--dry-run : Valida sin escribir}';

    protected $description = 'Importa catálogos electorales/territoriales desde CSV (con validación y transacción)';

    private const TIPOS_CASILLA = ['B', 'C', 'E', 'S', 'M'];

    private const UBICACIONES = ['urbana', 'no_urabana', ''];

    private const MODALIDADES = ['ordinaria', 'anticipado', 'extranjero', 'preventiva'];

    public function handle(): int
    {
        $recurso = (string) $this->argument('recurso');
        $archivo = (string) $this->argument('archivo');
        $entidadId = (int) $this->input->getOption('entidad');
        $dryRun = (bool) $this->input->getOption('dry-run');

        if (! in_array($recurso, ['municipios', 'distritos', 'secciones', 'casillas'], true)) {
            $this->error("Recurso desconocido: {$recurso}. Disponibles: municipios, distritos, secciones, casillas.");

            return self::FAILURE;
        }

        if (! is_file($archivo) || ! is_readable($archivo)) {
            $this->error("Archivo no legible: {$archivo}");

            return self::FAILURE;
        }

        if (! Entidad::query()->whereKey($entidadId)->exists()) {
            $this->error("La entidad {$entidadId} no existe en cat_entidades. Ejecuta primero los seeders.");

            return self::FAILURE;
        }

        $filas = $this->leerCsv($archivo);

        if ($filas === []) {
            $this->error('El CSV no contiene filas de datos.');

            return self::FAILURE;
        }

        try {
            return match ($recurso) {
                'municipios' => $this->importarMunicipios($filas, $entidadId, $dryRun),
                'distritos' => $this->importarDistritos($filas, $entidadId, $dryRun),
                'secciones' => $this->importarSecciones($filas, $entidadId, $dryRun),
                'casillas' => $this->importarCasillas($filas, $entidadId, $dryRun),
            };
        } catch (RuntimeException $e) {
            // Importación atómica: cualquier fila inválida revierte todo (RD-011).
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @return list<array<string, string>>
     */
    private function leerCsv(string $archivo): array
    {
        $handle = fopen($archivo, 'rb');

        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir {$archivo}");
        }

        $encabezado = fgetcsv($handle);

        if ($encabezado === false) {
            fclose($handle);

            return [];
        }

        // BOM UTF-8 y limpieza de encabezado.
        $encabezado[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $encabezado[0]);
        $encabezado = array_map(fn ($c): string => trim((string) $c), $encabezado);

        $filas = [];

        while (($fila = fgetcsv($handle)) !== false) {
            if (count(array_filter($fila, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue; // fila vacía
            }

            $filas[] = array_combine($encabezado, array_map(
                fn ($v) => trim((string) $v),
                array_pad($fila, count($encabezado), null),
            ));
        }

        fclose($handle);

        return $filas;
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function importarMunicipios(array $filas, int $entidadId, bool $dryRun): int
    {
        $this->validarEncabezado($filas, ['numero', 'clave', 'nombre']);

        $creados = 0;
        $actualizados = 0;

        DB::transaction(function () use ($filas, $entidadId, $dryRun, &$creados, &$actualizados) {
            foreach ($filas as $i => $fila) {
                $num = (int) ($fila['numero'] ?? 0);

                if ($num < 1 || $num > 999) {
                    throw new RuntimeException(sprintf('Fila %d: numero fuera de rango 1..999', $i + 2));
                }

                if (($fila['nombre'] ?? '') === '') {
                    throw new RuntimeException(sprintf('Fila %d: nombre requerido', $i + 2));
                }

                $existe = Municipio::query()
                    ->where('entidad_id', $entidadId)
                    ->where('numero', $num)
                    ->first();

                if ($dryRun) {
                    $this->line(sprintf('[dry-run] municipio %d %s (%s)', $num, $fila['nombre'], $existe ? 'actualiza' : 'crea'));

                    continue;
                }

                Municipio::query()->updateOrCreate(
                    ['entidad_id' => $entidadId, 'numero' => $num],
                    ['clave' => ($fila['clave'] ?? '') !== '' ? $fila['clave'] : null, 'nombre' => $fila['nombre']],
                );

                $existe ? $actualizados++ : $creados++;
            }
        });

        return $this->resumen('municipios', $creados, $actualizados, $dryRun);
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function importarDistritos(array $filas, int $entidadId, bool $dryRun): int
    {
        $this->validarEncabezado($filas, ['numero', 'nombre']);

        $creados = 0;
        $actualizados = 0;

        DB::transaction(function () use ($filas, $entidadId, $dryRun, &$creados, &$actualizados) {
            foreach ($filas as $i => $fila) {
                $linea = $i + 2;
                $num = (int) ($fila['numero'] ?? 0);

                if ($num < 1) {
                    throw new RuntimeException(sprintf('Fila %d: numero inválido', $linea));
                }

                if (($fila['nombre'] ?? '') === '') {
                    throw new RuntimeException(sprintf('Fila %d: nombre requerido', $linea));
                }

                $cabeceraId = null;
                $numCabecera = (int) ($fila['cabecera_numero'] ?? 0);

                if ($numCabecera > 0) {
                    $cabecera = Municipio::query()
                        ->where('entidad_id', $entidadId)
                        ->where('numero', $numCabecera)
                        ->first();

                    if ($cabecera === null) {
                        throw new RuntimeException(sprintf('Fila %d: municipio cabecera %d no existe', $linea, $numCabecera));
                    }

                    $cabeceraId = $cabecera->id;
                }

                $existe = DistritoLocal::query()
                    ->where('entidad_id', $entidadId)
                    ->where('numero', $num)
                    ->first();

                if ($dryRun) {
                    $this->line(sprintf('[dry-run] distrito %d %s (%s)', $num, $fila['nombre'], $existe ? 'actualiza' : 'crea'));

                    continue;
                }

                DistritoLocal::query()->updateOrCreate(
                    ['entidad_id' => $entidadId, 'numero' => $num],
                    ['nombre' => $fila['nombre'], 'cabecera_municipio_id' => $cabeceraId],
                );

                $existe ? $actualizados++ : $creados++;
            }
        });

        return $this->resumen('distritos', $creados, $actualizados, $dryRun);
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function importarSecciones(array $filas, int $entidadId, bool $dryRun): int
    {
        $this->validarEncabezado($filas, ['numero']);

        $creados = 0;
        $actualizados = 0;

        DB::transaction(function () use ($filas, $entidadId, $dryRun, &$creados, &$actualizados) {
            foreach ($filas as $i => $fila) {
                $linea = $i + 2;
                $num = (int) ($fila['numero'] ?? 0);

                if ($num < 1) {
                    throw new RuntimeException(sprintf('Fila %d: numero inválido', $linea));
                }

                $distritoId = null;
                $numDistrito = (int) ($fila['distrito_numero'] ?? 0);

                if ($numDistrito > 0) {
                    $distrito = DistritoLocal::query()
                        ->where('entidad_id', $entidadId)
                        ->where('numero', $numDistrito)
                        ->first();

                    if ($distrito === null) {
                        throw new RuntimeException(sprintf('Fila %d: distrito %d no existe', $linea, $numDistrito));
                    }

                    $distritoId = $distrito->id;
                }

                $municipioId = null;
                $numMunicipio = (int) ($fila['municipio_numero'] ?? 0);

                if ($numMunicipio > 0) {
                    $municipio = Municipio::query()
                        ->where('entidad_id', $entidadId)
                        ->where('numero', $numMunicipio)
                        ->first();

                    if ($municipio === null) {
                        throw new RuntimeException(sprintf('Fila %d: municipio %d no existe', $linea, $numMunicipio));
                    }

                    $municipioId = $municipio->id;
                }

                $existe = Seccion::query()
                    ->where('entidad_id', $entidadId)
                    ->where('numero', $num)
                    ->first();

                if ($dryRun) {
                    $this->line(sprintf('[dry-run] sección %d (%s)', $num, $existe ? 'actualiza' : 'crea'));

                    continue;
                }

                Seccion::query()->updateOrCreate(
                    ['entidad_id' => $entidadId, 'numero' => $num],
                    ['distrito_id' => $distritoId, 'municipio_id' => $municipioId],
                );

                $existe ? $actualizados++ : $creados++;
            }
        });

        return $this->resumen('secciones', $creados, $actualizados, $dryRun);
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function importarCasillas(array $filas, int $entidadId, bool $dryRun): int
    {
        $this->validarEncabezado($filas, ['clave_casilla', 'id_casilla', 'tipo_casilla', 'numero_municipio', 'lista_nominal']);

        $creados = 0;
        $actualizados = 0;

        DB::transaction(function () use ($filas, $entidadId, $dryRun, &$creados, &$actualizados) {
            foreach ($filas as $i => $fila) {
                $linea = $i + 2;
                $erroresFila = [];

                $clave = $fila['clave_casilla'] ?? '';
                $idCasilla = (int) ($fila['id_casilla'] ?? 0);
                $tipo = $fila['tipo_casilla'] ?? '';
                $numMunicipio = (int) ($fila['numero_municipio'] ?? 0);
                $listaNominal = (int) ($fila['lista_nominal'] ?? -1);
                $numDistrito = (int) ($fila['numero_distrito'] ?? 0);
                $numSeccion = (int) ($fila['numero_seccion'] ?? 0);
                $modalidad = $fila['modalidad'] ?? 'ordinaria';
                $ubicacion = $fila['ubicacion'] ?? '';
                $ext = (int) ($fila['ext_contigua'] ?? 0);

                if ($clave === '') {
                    $erroresFila[] = 'clave_casilla requerida';
                }

                if ($idCasilla < 1) {
                    $erroresFila[] = 'id_casilla inválida';
                }

                if (! in_array($tipo, self::TIPOS_CASILLA, true)) {
                    $erroresFila[] = "tipo_casilla inválido ({$tipo}); esperados ".implode('/', self::TIPOS_CASILLA);
                }

                if ($listaNominal < 0) {
                    $erroresFila[] = 'lista_nominal requerida (>= 0)';
                }

                if (! in_array($modalidad, self::MODALIDADES, true)) {
                    $erroresFila[] = "modalidad inválida ({$modalidad})";
                }

                if (! in_array($ubicacion, self::UBICACIONES, true)) {
                    $erroresFila[] = "ubicación inválida ({$ubicacion}); esperadas urbana/no_urabana/vacía";
                }

                // Reglas de mesa/contigua (CK de cat_casillas).
                if ($tipo === 'M' && ($numSeccion !== 0 || $ubicacion !== '')) {
                    $erroresFila[] = 'mesa de escrutinio (M) no debe tener sección ni ubicación';
                }

                if ($tipo === 'C' && $ext < 1) {
                    $erroresFila[] = 'casilla contigua (C) requiere ext_contigua';
                }

                $municipio = Municipio::query()
                    ->where('entidad_id', $entidadId)
                    ->where('numero', $numMunicipio)
                    ->first();

                if ($municipio === null) {
                    $erroresFila[] = "municipio {$numMunicipio} no existe (importa primero 'municipios')";
                }

                $distrito = null;
                if ($numDistrito > 0) {
                    $distrito = DistritoLocal::query()
                        ->where('entidad_id', $entidadId)
                        ->where('numero', $numDistrito)
                        ->first();

                    if ($distrito === null) {
                        $erroresFila[] = "distrito {$numDistrito} no existe";
                    }
                }

                $seccion = null;
                if ($numSeccion > 0) {
                    $seccion = Seccion::query()
                        ->where('entidad_id', $entidadId)
                        ->where('numero', $numSeccion)
                        ->first();

                    if ($seccion === null) {
                        $erroresFila[] = "sección {$numSeccion} no existe";
                    }
                }

                if ($erroresFila !== []) {
                    throw new RuntimeException(sprintf('Fila %d (%s): %s', $linea, $clave, implode('; ', $erroresFila)));
                }

                $existe = Casilla::query()->where('clave_casilla', $clave)->first();

                if ($dryRun) {
                    $this->line(sprintf('[dry-run] casilla %s (%s)', $clave, $existe ? 'actualiza' : 'crea'));

                    continue;
                }

                Casilla::query()->updateOrCreate(
                    ['clave_casilla' => $clave],
                    [
                        'entidad_id' => $entidadId,
                        'distrito_id' => $distrito?->id,
                        'municipio_id' => $municipio->id,
                        'seccion_id' => $seccion?->id,
                        'id_casilla' => $idCasilla,
                        'tipo_casilla' => $tipo,
                        'ext_contigua' => $ext > 0 ? $ext : null,
                        'ubicacion' => $ubicacion !== '' ? $ubicacion : null,
                        'lista_nominal' => $listaNominal,
                        'modalidad' => $modalidad,
                    ],
                );

                $existe ? $actualizados++ : $creados++;
            }
        });

        return $this->resumen('casillas', $creados, $actualizados, $dryRun);
    }

    /**
     * @param  list<array<string, string>>  $filas
     * @param  list<string>  $esperadas
     */
    private function validarEncabezado(array $filas, array $esperadas): void
    {
        $columnas = array_keys($filas[0] ?? []);
        $faltantes = array_diff($esperadas, $columnas);

        if ($faltantes !== []) {
            throw new RuntimeException('Faltan columnas en el CSV: '.implode(', ', $faltantes));
        }
    }

    private function resumen(string $recurso, int $creados, int $actualizados, bool $dryRun): int
    {
        if ($dryRun) {
            $this->info("Validación completada para {$recurso} (dry-run: no se escribió nada).");

            return self::SUCCESS;
        }

        $this->info("{$recurso}: {$creados} creados, {$actualizados} actualizados.");

        return self::SUCCESS;
    }
}
