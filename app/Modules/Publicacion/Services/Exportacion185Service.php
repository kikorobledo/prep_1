<?php

namespace App\Modules\Publicacion\Services;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\OpcionVoto;
use App\Modules\Publicacion\Models\ActaPublicada;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Generador de la base de datos descargable Formato 18.5 (Fase 3, CP-11).
 *
 * Estructura PROVISIONAL (ABIERTO-06: el expediente solo tiene extractos del
 * RE; conseguir el anexo 18.5 completo es pendiente de la Secretaría Técnica).
 * La nomenclatura de ZIP y los campos núcleo (CLAVE_ACTA, CONTABILIZADA,
 * NO_REGISTRADAS, NULOS, TOTAL_VOTOS_CALCULADO, ESTADO_ACTA mapeado) siguen
 * el LEEME del paquete de prueba; las columnas dinámicas de votos y el
 * orden exacto se ratificarán contra el formato oficial (Gate 3 / CP-11).
 *
 * - CSV UTF-8 con BOM (convención 18.5; confirmar con el oficial).
 * - LEEME.txt con marca visible de datos simulados cuando aplica.
 * - Hash SHA-256 por archivo y hash de paquete (ZIP) verificables (RD-070).
 * - Almacenamiento fuera del webroot (disk private), nombres versionados.
 */
class Exportacion185Service
{
    /**
     * Genera CSV, LEEME y ZIP del corte; registra pub_archivos_publicados.
     *
     * @return list<ArchivoPublicado>
     */
    public function exportar(CortePublicacion $corte): array
    {
        $eleccion = $corte->eleccion;
        $disk = Storage::disk((string) config('prep.publicacion.disk', 'private'));
        $dir = sprintf('publicaciones/%d', $corte->id);

        $snapshots = $corte->actasPublicadas()->get();
        $opciones = OpcionVoto::query()
            ->where('election_id', $eleccion->id)
            ->orderBy('id')
            ->get();

        $archivos = [
            'csv_actas' => $this->nombreBase($corte, $eleccion, 'ACTAS').'.csv',
            'csv_candidaturas' => $this->nombreBase($corte, $eleccion, 'CANDIDATURAS').'.csv',
            'leeme' => 'LEEME.txt',
        ];

        $contenidos = [
            'csv_actas' => $this->csvActas($snapshots, $opciones),
            'csv_candidaturas' => $this->csvCandidaturas($opciones),
            'leeme' => $this->leeme($corte),
        ];

        foreach ($contenidos as $tipo => $contenido) {
            $disk->put("{$dir}/{$archivos[$tipo]}", $contenido);
        }

        // ZIP global de la elección (nomenclatura oficial: {etiqueta}_PREP_{ELECCION}_{ENTIDAD}.zip).
        $nombreZip = sprintf('%s_PREP_%s_MICH.zip', $corte->etiqueta, $eleccion->clave);
        $zipBytes = $this->generarZip($disk, $dir, $archivos, $nombreZip);
        $disk->put("{$dir}/{$nombreZip}", $zipBytes);

        $hashPaquete = hash('sha256', $zipBytes);

        $registrados = [];

        foreach ($archivos as $tipo => $nombre) {
            $contenido = $contenidos[$tipo];

            $registrados[] = ArchivoPublicado::query()->create([
                'corte_id' => $corte->id,
                'election_id' => $eleccion->id,
                'tipo' => $tipo,
                'nombre_oficial' => $nombre,
                'ruta' => "{$dir}/{$nombre}",
                'hash_sha256' => hash('sha256', $contenido),
                'tamano_bytes' => strlen($contenido),
                'fecha_publicacion' => now(),
            ]);
        }

        $registrados[] = ArchivoPublicado::query()->create([
            'corte_id' => $corte->id,
            'election_id' => $eleccion->id,
            'tipo' => 'zip',
            'nombre_oficial' => $nombreZip,
            'ruta' => "{$dir}/{$nombreZip}",
            'hash_sha256' => $hashPaquete,
            'tamano_bytes' => strlen($zipBytes),
            'fecha_publicacion' => now(),
        ]);

        return $registrados;
    }

    /**
     * CSV de actas: una fila por snapshot publicado.
     *
     * @param  Collection<int, ActaPublicada>  $snapshots
     * @param  Collection<int, OpcionVoto>  $opciones
     */
    private function csvActas(Collection $snapshots, Collection $opciones): string
    {
        $columnasVotos = $opciones->map(fn (OpcionVoto $o): string => 'VOTOS_'.$o->id_candidatura);

        $encabezado = array_merge(
            [
                'CLAVE_ACTA', 'ID_ELECCION', 'TIPO_ACTA', 'CLAVE_CASILLA',
                'ID_MUNICIPIO', 'ID_DISTRITO', 'ID_SECCION',
                'ESTADO_ACTA', 'CONTABILIZADA', 'TOTAL_VOTOS_CALCULADO',
                'NO_REGISTRADAS', 'NULOS',
            ],
            $columnasVotos->all(),
            ['OBSERVACIONES', 'FUERA_DE_CATALOGO', 'SIMULADO'],
        );

        $filas = [$this->filaCsv($encabezado)];

        foreach ($snapshots as $publicada) {
            $d = $publicada->datos_snapshot;

            $votosPorCandidatura = [];

            foreach ($opciones as $opcion) {
                $votosPorCandidatura[] = (string) ($d['VOTOS'][(string) $opcion->id] ?? 0);
            }

            $filas[] = $this->filaCsv(array_merge([
                $d['CLAVE_ACTA'],
                $d['ID_ELECCION'],
                $d['TIPO_ACTA'],
                $d['CLAVE_CASILLA'] ?? '',
                (string) ($d['ID_MUNICIPIO'] ?? ''),
                (string) ($d['ID_DISTRITO'] ?? ''),
                (string) ($d['ID_SECCION'] ?? ''),
                $d['ESTADO_ACTA'],
                (string) $d['CONTABILIZADA'],
                (string) $d['TOTAL_VOTOS_CALCULADO'],
                (string) $d['NO_REGISTRADAS'],
                (string) $d['NULOS'],
            ], $votosPorCandidatura, [
                (string) ($d['OBSERVACIONES'] ?? ''),
                $d['FUERA_DE_CATALOGO'] ? '1' : '0',
                $d['SIMULADO'] ? '1' : '0',
            ]));
        }

        return $this->csvFinal($filas);
    }

    /**
     * CSV del catálogo de candidaturas del corte.
     *
     * @param  Collection<int, OpcionVoto>  $opciones
     */
    private function csvCandidaturas(Collection $opciones): string
    {
        $filas = [$this->filaCsv(['ID_CANDIDATURA', 'NOMBRE', 'TIPO', 'NIVEL', 'ID_ELECCION', 'SIMULADO'])];

        foreach ($opciones as $opcion) {
            $filas[] = $this->filaCsv([
                (string) $opcion->id_candidatura,
                $opcion->nombre,
                $opcion->tipo,
                $opcion->nivel,
                $opcion->eleccion->clave,
                config('prep.simulado', true) ? '1' : '0',
            ]);
        }

        return $this->csvFinal($filas);
    }

    /**
     * LEEME.txt: instrucciones, estructura, reglas de agregación y advertencias.
     */
    private function leeme(CortePublicacion $corte): string
    {
        $simulado = config('prep.simulado', true);

        $lineas = [
            'BASE DE DATOS PREP — FORMATO 18.5 (ESTRUCTURA PROVISIONAL)',
            '=============================================================',
            '',
        ];

        if ($simulado) {
            $lineas = array_merge($lineas, [
                '*** DATOS DE PRUEBA / SIMULADOS ***',
                'Este paquete contiene datos SINTÉTICOS de desarrollo/QA.',
                'NO usar para resultados oficiales. (RD-059/RD-063)',
                '',
            ]);
        }

        $lineas = array_merge($lineas, [
            "Elección: {$corte->eleccion->nombre} ({$corte->eleccion->clave})",
            "Corte: {$corte->etiqueta} (#{$corte->numero_corte}) — {$corte->fecha_hora}",
            '',
            'ARCHIVOS:',
            "  {$corte->etiqueta}_{$corte->eleccion->clave}_ACTAS.csv        — una fila por acta publicada.",
            "  {$corte->etiqueta}_{$corte->eleccion->clave}_CANDIDATURAS.csv — catálogo de opciones de voto.",
            '  LEEME.txt                                     — este archivo.',
            '',
            'REGLAS DE AGREGACIÓN (OBLIGATORIAS):',
            '  1. Filtrar CONTABILIZADA=1 antes de acumular votos (regla de oro).',
            '  2. Las actas no contabilizadas y fuera de catálogo se publican pero NO suman.',
            '  3. En diputaciones: MR y RP separados; el resumen de entidad sí suma MR+RP.',
            '  4. TOTAL_VOTOS_CALCULADO es la base de agregados; TOTAL_VOTOS_ASENTADO solo',
            '     informativo (no usado aquí).',
            '  5. Porcentajes truncados a 4 decimales (nunca redondeados).',
            '',
            'INTEGRIDAD:',
            '  Cada archivo lleva hash SHA-256 en pub_archivos_publicados y el ZIP un',
            '  hash de paquete (pub_cortes_publicacion.hash_paquete). Verifique antes de',
            '  difundir. Publicación inmutable: toda corrección es un nuevo corte.',
            '',
            'ADVERTENCIAS:',
            '  - Estructura 18.5 PROVISIONAL: el expediente no incluye el anexo completo',
            '    del RE (ABIERTO-06); ratificar contra el formato oficial (CP-11).',
            '  - Catálogos de candidaturas provisionales hasta la carga oficial.',
            '  - UTF-8 con BOM; separador coma; CRLF en el CSV.',
        ]);

        return implode("\r\n", $lineas)."\r\n";
    }

    /**
     * Empaqueta los archivos del corte en el ZIP de la elección.
     *
     * @param  array<string, string>  $archivos  tipo => nombre
     * @return string bytes del ZIP
     */
    private function generarZip(FilesystemAdapter $disk, string $dir, array $archivos, string $nombreZip): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'prep_zip_');

        if ($temp === false) {
            throw new RuntimeException('No se pudo crear el ZIP temporal.');
        }

        $zip = new ZipArchive;

        if ($zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($temp);

            throw new RuntimeException('No se pudo abrir el ZIP temporal.');
        }

        foreach ($archivos as $nombre) {
            $local = $disk->path("{$dir}/{$nombre}");
            $zip->addFile($local, $nombre);
        }

        $zip->close();

        $bytes = file_get_contents($temp);
        @unlink($temp);

        if ($bytes === false) {
            throw new RuntimeException('No se pudo leer el ZIP generado.');
        }

        return $bytes;
    }

    /**
     * Nombre base con nomenclatura oficial 18.5 (etiqueta + elección + pieza).
     */
    private function nombreBase(CortePublicacion $corte, Eleccion $eleccion, string $pieza): string
    {
        return sprintf('%s_%s_%s', $corte->etiqueta, $eleccion->clave, $pieza);
    }

    /**
     * @param  list<string>  $valores
     */
    private function filaCsv(array $valores): string
    {
        $campos = array_map(static function (string $valor): string {
            // Citado RFC 4180: comillas dobles si contiene separador, comillas,
            // CR o LF.
            if (strpbrk($valor, ",\"\r\n") !== false) {
                return '"'.str_replace('"', '""', $valor).'"';
            }

            return $valor;
        }, $valores);

        return implode(',', $campos);
    }

    /**
     * CSV final: BOM UTF-8 + CRLF (convención 18.5; confirmar con el oficial).
     *
     * @param  list<string>  $filas
     */
    private function csvFinal(array $filas): string
    {
        return "\xEF\xBB\xBF".implode("\r\n", $filas)."\r\n";
    }
}
