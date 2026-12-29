<?php

namespace App\Modules\Simulacion\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\Entidad;
use App\Modules\Catalogos\Models\Municipio;
use App\Modules\Catalogos\Models\OpcionVoto;
use App\Modules\Identidad\Models\Usuario;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResultadoAgregado;
use App\Modules\Publicacion\Services\PublicacionService;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Simulacros del PREP (Fase 6, §4.10 — Gate 6).
 *
 * Permite ensayar el ciclo completo SIN depender de los paquetes del
 * prototipo (PREP/*.zip no están en el repo): genera datos sintéticos
 * deterministas etiquetados [SIMULADO] (RD-059/RD-063), produce un paquete
 * de referencia (CSV 18.5 provisional, ABIERTO-06), carga paquetes propios y
 * concilia cortes contra la referencia (CP-07 externo).
 *
 * Salvaguarda: los métodos de escritura exigen PREP_SIMULADO=true para no
 * ensayar contra datos reales (RD-059).
 *
 * Los votos son DETERMINISTAS (fórmula por índice, sin azar): dos simulacros
 * con los mismos parámetros producen los mismos totales — evidencia
 * reproducible (RD-003).
 */
class SimulacionService
{
    public const MARCA = '[SIMULADO]';

    public function __construct(
        private readonly PublicacionService $publicacion,
    ) {}

    /**
     * Genera datos sintéticos deterministas para un simulacro: municipios,
     * casillas, actas esperadas, opciones de voto y actas en oltp con
     * capturas. Idempotente por claves SIM-* (re-ejecutar no duplica).
     *
     * Composición por diseño (cobertura CP-08 en el simulacro):
     *  - 1 de cada 10 actas: NO contabilizada (excede lista nominal);
     *  - 1 de cada 12 actas: fuera de catálogo (sin acta esperada).
     *
     * @return array{eleccion: string, municipios: int, casillas: int, actas: int, opciones: int}
     */
    public function generarDatos(Eleccion $eleccion, int $municipios = 5, int $actasPorMunicipio = 4, int $opciones = 4): array
    {
        $this->exigirSimulacion();

        $entidad = Entidad::query()->firstOrCreate(
            ['id' => 16],
            ['clave' => 'MIC', 'nombre' => 'Michoacán', 'abreviatura' => 'MIC'],
        );

        // Opciones de voto (nivel entidad: compatibles con cualquier elección).
        $idsOpciones = [];

        for ($i = 1; $i <= $opciones; $i++) {
            $idCandidatura = 9500 + $i;

            $opcion = OpcionVoto::query()->firstOrCreate(
                ['election_id' => $eleccion->id, 'id_candidatura' => $idCandidatura, 'id_distrito' => null, 'id_municipio' => null],
                ['tipo' => 'partido', 'nivel' => 'entidad', 'nombre' => self::MARCA.' Opción '.$idCandidatura],
            );

            $idsOpciones[] = (int) $opcion->id;
        }

        $casillasCreadas = 0;
        $actasCreadas = 0;
        $n = 0;

        for ($m = 1; $m <= $municipios; $m++) {
            $numeroMunicipio = 910 + $m;

            $municipio = Municipio::query()->firstOrCreate(
                ['entidad_id' => $entidad->id, 'numero' => $numeroMunicipio],
                ['clave' => (string) $numeroMunicipio, 'nombre' => self::MARCA.' Municipio '.$numeroMunicipio],
            );

            for ($c = 1; $c <= $actasPorMunicipio; $c++) {
                $n++;

                // Claves deterministas: idempotencia por primera ejecución.
                $claveCasilla = sprintf('16SIM%03dB%04d', $numeroMunicipio, $c);
                $claveActa = sprintf('SIM-%s-%05d', $eleccion->clave, $n);

                if (Acta::query()->where('clave_acta', $claveActa)->exists()) {
                    continue; // ya generada en una ejecución previa
                }

                $listaNominal = 800 + ($n % 5) * 50;
                $esNoContabilizada = $n % 10 === 0;
                $esFueraCatalogo = $n % 12 === 0;

                if ($esFueraCatalogo) {
                    // Fuera de catálogo: sin acta esperada ni casilla; se
                    // publica con tratamiento separado y NO suma (CP-08).
                    $this->crearActaSimulada($eleccion, null, null, $claveActa, null, null, null);
                    $actasCreadas++;

                    continue;
                }

                $casilla = Casilla::query()->firstOrCreate(
                    ['clave_casilla' => $claveCasilla],
                    [
                        'entidad_id' => $entidad->id,
                        'municipio_id' => $municipio->id,
                        'distrito_id' => null,
                        'id_casilla' => $c,
                        'tipo_casilla' => Casilla::TIPO_BASICA,
                        'ubicacion' => 'urbana',
                        'lista_nominal' => $listaNominal,
                        'modalidad' => 'ordinaria',
                        'estatus' => 'activa',
                    ],
                );

                $esperada = ActaEsperada::query()->firstOrCreate([
                    'election_id' => $eleccion->id,
                    'casilla_id' => $casilla->id,
                    'tipo_acta' => Acta::TIPO_MR,
                ]);

                $votos = $this->votosPara($n, $idsOpciones);

                if ($esNoContabilizada) {
                    // Excede lista nominal a propósito (regla CP-08).
                    $primeraOpcion = $idsOpciones[0];
                    $votos[$primeraOpcion] += $listaNominal + 50 - array_sum($votos);
                }

                $acta = $this->crearActaSimulada(
                    $eleccion,
                    (int) $esperada->id,
                    (int) $casilla->id,
                    $claveActa,
                    $votos,
                    $esNoContabilizada ? false : true,
                    $esNoContabilizada ? 'excede_lista_nominal' : null,
                );

                if ($acta !== null) {
                    $this->crearCapturaSimulada($acta, $votos);
                    $actasCreadas++;
                    $casillasCreadas++;
                }
            }
        }

        return [
            'eleccion' => $eleccion->clave,
            'municipios' => $municipios,
            'casillas' => $casillasCreadas,
            'actas' => $actasCreadas,
            'opciones' => count($idsOpciones),
        ];
    }

    /**
     * Genera el paquete de referencia (ZIP con ACTAS.csv + LEEME.txt) a
     * partir de las actas SIM-* de la elección. Sirve como "CSV de
     * referencia" para la conciliación externa (CP-07).
     *
     * @return string ruta del ZIP en el disk private
     */
    public function generarReferencia(Eleccion $eleccion): string
    {
        $this->exigirSimulacion();

        $actas = Acta::query()
            ->where('election_id', $eleccion->id)
            ->where('clave_acta', 'like', 'SIM-'.$eleccion->clave.'-%')
            ->with(['casilla', 'capturas' => fn ($q) => $q->orderByDesc('intento')->limit(1)])
            ->get();

        $opciones = OpcionVoto::query()
            ->where('election_id', $eleccion->id)
            ->orderBy('id')
            ->get();

        $columnas = array_merge(
            ['CLAVE_ACTA', 'ID_ELECCION', 'TIPO_ACTA', 'CLAVE_CASILLA', 'ID_MUNICIPIO', 'ESTADO_ACTA', 'CONTABILIZADA', 'TOTAL_VOTOS_CALCULADO', 'NO_REGISTRADAS', 'NULOS'],
            $opciones->map(fn (OpcionVoto $o): string => 'VOTOS_'.$o->id_candidatura)->all(),
            ['SIMULADO'],
        );

        $filas = [implode(',', $columnas)];

        foreach ($actas as $acta) {
            $captura = $acta->capturas->first();
            $datos = $captura !== null ? $captura->datos : [];
            $casilla = $acta->casilla_id !== null ? $acta->casilla : null;

            $claveCasilla = '';
            $municipioId = '';

            if ($casilla !== null) {
                $claveCasilla = $casilla->clave_casilla;
                $municipioId = (string) $casilla->municipio_id;
            }

            $votos = [];

            foreach ($opciones as $opcion) {
                $votos[] = (int) ($datos['votos'][(string) $opcion->id] ?? 0);
            }

            $filas[] = implode(',', array_merge([
                $acta->clave_acta,
                $eleccion->clave,
                $acta->tipo_acta,
                $claveCasilla,
                $municipioId,
                $acta->estado,
                $acta->contabilizada === true ? '1' : '0',
                (string) $this->totalDe($datos),
                (string) (int) ($datos['no_registradas'] ?? 0),
                (string) (int) ($datos['nulos'] ?? 0),
            ], array_map('strval', $votos), [
                config('prep.simulado', true) ? '1' : '0',
            ]));
        }

        $leeme = implode("\r\n", [
            'PAQUETE DE REFERENCIA — SIMULACRO PREP',
            '======================================',
            '',
            self::MARCA.' Datos sintéticos deterministas (RD-059/RD-063).',
            'NO usar como resultados oficiales ni como CSV del prototipo.',
            '',
            "Elección: {$eleccion->nombre} ({$eleccion->clave})",
            'Generado: '.now()->toIso8601String(),
            '',
            'Contenido: ACTAS.csv (una fila por acta SIM-*) + este LEEME.',
            'Estructura 18.5 PROVISIONAL (ABIERTO-06).',
            'Uso: simulacion:conciliar contra el corte generado (CP-07).',
        ])."\r\n";

        $dir = 'simulacion';
        $base = sprintf('REFERENCIA_%s_%s', $eleccion->clave, now()->format('Ymd_His'));

        // Se construye en directorio temporal: solo se persiste el ZIP final
        // (sin archivos intermedios en el disk — RD-015).
        $tempDir = sys_get_temp_dir().'/prep_sim_pkg_'.uniqid();
        mkdir($tempDir, 0700, true);

        file_put_contents($tempDir.'/ACTAS.csv', "\xEF\xBB\xBF".implode("\r\n", $filas)."\r\n");
        file_put_contents($tempDir.'/LEEME.txt', $leeme);

        $zipNombre = "{$dir}/{$base}.zip";
        $zip = new ZipArchive;

        if ($zip->open($tempDir.'/paquete.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el ZIP de referencia.');
        }

        $zip->addFile($tempDir.'/ACTAS.csv', 'ACTAS.csv');
        $zip->addFile($tempDir.'/LEEME.txt', 'LEEME.txt');
        $zip->close();

        Storage::disk('private')->put($zipNombre, (string) file_get_contents($tempDir.'/paquete.zip'));

        foreach (['ACTAS.csv', 'LEEME.txt', 'paquete.zip'] as $archivo) {
            @unlink($tempDir.'/'.$archivo);
        }

        @rmdir($tempDir);

        return $zipNombre;
    }

    /**
     * Carga un paquete propio (ZIP o CSV de actas, estructura 18.5
     * provisional) en la elección: crea opciones desde CANDIDATURAS.csv y
     * actas con capturas. Idempotente por clave_acta.
     *
     * @return array{cargadas: int, omitidas: int, opciones: int}
     */
    public function cargarPaquete(Eleccion $eleccion, string $ruta): array
    {
        $this->exigirSimulacion();

        $absoluta = $this->resolverRuta($ruta);

        if (! is_file($absoluta)) {
            throw new RuntimeException("Paquete no encontrado: {$ruta}");
        }

        $extension = strtolower((string) pathinfo($absoluta, PATHINFO_EXTENSION));

        if ($extension === 'zip') {
            $tempDir = sys_get_temp_dir().'/prep_sim_'.uniqid();
            mkdir($tempDir, 0700, true);

            $zip = new ZipArchive;

            if ($zip->open($absoluta) !== true) {
                throw new RuntimeException("ZIP ilegible: {$ruta}");
            }

            $zip->extractTo($tempDir);
            $zip->close();

            $csvActas = $this->buscarArchivo($tempDir, 'ACTAS');
            $csvCandidaturas = $this->buscarArchivo($tempDir, 'CANDIDATURAS');
        } else {
            $csvActas = $absoluta;
            $csvCandidaturas = null;
        }

        if ($csvActas === null) {
            throw new RuntimeException('El paquete no contiene ACTAS.csv.');
        }

        // Opciones desde CANDIDATURAS.csv (si el paquete las trae).
        $opcionesCreadas = 0;

        if ($csvCandidaturas !== null) {
            foreach ($this->leerCsv($csvCandidaturas) as $fila) {
                $idCandidatura = (int) ($fila['ID_CANDIDATURA'] ?? 0);

                if ($idCandidatura <= 0) {
                    continue;
                }

                OpcionVoto::query()->firstOrCreate(
                    ['election_id' => $eleccion->id, 'id_candidatura' => $idCandidatura, 'id_distrito' => null, 'id_municipio' => null],
                    ['tipo' => 'partido', 'nivel' => 'entidad', 'nombre' => (string) ($fila['NOMBRE'] ?? self::MARCA.' Candidatura '.$idCandidatura)],
                );

                $opcionesCreadas++;
            }
        }

        $opciones = OpcionVoto::query()->where('election_id', $eleccion->id)->orderBy('id')->get()->keyBy('id');

        $cargadas = 0;
        $omitidas = 0;
        $usuarioId = Usuario::query()->where('activo', true)->orderBy('id')->value('id');

        foreach ($this->leerCsv($csvActas) as $fila) {
            $claveActa = (string) ($fila['CLAVE_ACTA'] ?? '');

            if ($claveActa === '' || Acta::query()->where('clave_acta', $claveActa)->exists()) {
                $omitidas++;

                continue; // idempotente por clave
            }

            $contabilizada = (int) ($fila['CONTABILIZADA'] ?? 0) === 1;
            $tipoActa = (string) ($fila['TIPO_ACTA'] ?? Acta::TIPO_MR);

            // La casilla se resuelve contra el catálogo oficial (no se crean
            // casillas por carga). Sin casilla en catálogo, el acta es FUERA
            // DE CATÁLOGO por definición (D-03/CP-08) y no contabiliza.
            $claveCasilla = (string) ($fila['CLAVE_CASILLA'] ?? '');
            $casilla = $claveCasilla !== ''
                ? Casilla::query()->where('clave_casilla', $claveCasilla)->first()
                : null;

            $esperadaId = null;

            if ($casilla !== null) {
                $esperada = ActaEsperada::query()->firstOrCreate([
                    'election_id' => $eleccion->id,
                    'casilla_id' => $casilla->id,
                    'tipo_acta' => $tipoActa,
                ]);

                $esperadaId = $esperada->id;
            }

            $votos = [];

            foreach ($opciones as $opcion) {
                $voto = (int) ($fila['VOTOS_'.$opcion->id_candidatura] ?? 0);

                if ($voto > 0) {
                    $votos[$opcion->id] = $voto;
                }
            }

            $acta = Acta::query()->create([
                'election_id' => $eleccion->id,
                'acta_esperada_id' => $esperadaId,
                'casilla_id' => $casilla?->id,
                'tipo_acta' => $tipoActa,
                'clave_acta' => $claveActa,
                'estado' => match (true) {
                    $esperadaId === null => Acta::ESTADO_FUERA_CATALOGO,
                    $contabilizada => Acta::ESTADO_CONTABILIZADA,
                    default => Acta::ESTADO_NO_CONTABILIZADA,
                },
                'origen' => 'CATD',
                'fecha_acopio' => now(),
                'contabilizada' => $esperadaId === null ? null : $contabilizada,
                'motivo_no_contabilizacion' => match (true) {
                    $esperadaId === null => null,
                    $contabilizada => null,
                    default => 'otro',
                },
                'observaciones' => self::MARCA.' carga de paquete de simulación',
            ]);

            if ($usuarioId !== null) {
                Captura::query()->create([
                    'acta_id' => $acta->id,
                    'usuario_id' => $usuarioId,
                    'intento' => 1,
                    'ciega' => false,
                    'datos' => [
                        'votos' => $votos,
                        'no_registradas' => (int) ($fila['NO_REGISTRADAS'] ?? 0),
                        'nulos' => (int) ($fila['NULOS'] ?? 0),
                    ],
                    'estado' => 'enviada',
                    'fecha_hora' => now(),
                ]);
            }

            $cargadas++;
        }

        return ['cargadas' => $cargadas, 'omitidas' => $omitidas, 'opciones' => $opcionesCreadas];
    }

    /**
     * Conciliación externa (CP-07): compara el corte publicado contra los
     * totales del paquete de referencia.
     *
     * @return array{concilia: bool, diferencias: list<array<string, mixed>>}
     */
    public function conciliarConReferencia(CortePublicacion $corte, string $rutaReferencia): array
    {
        $absoluta = $this->resolverRuta($rutaReferencia);

        if (! is_file($absoluta)) {
            throw new RuntimeException("Referencia no encontrada: {$rutaReferencia}");
        }

        $extension = strtolower((string) pathinfo($absoluta, PATHINFO_EXTENSION));
        $csvActas = null;

        if ($extension === 'zip') {
            $tempDir = sys_get_temp_dir().'/prep_sim_ref_'.uniqid();
            mkdir($tempDir, 0700, true);

            $zip = new ZipArchive;

            if ($zip->open($absoluta) !== true) {
                throw new RuntimeException("ZIP ilegible: {$rutaReferencia}");
            }

            $zip->extractTo($tempDir);
            $zip->close();

            $csvActas = $this->buscarArchivo($tempDir, 'ACTAS');
        } else {
            $csvActas = $absoluta;
        }

        if ($csvActas === null) {
            throw new RuntimeException('La referencia no contiene ACTAS.csv.');
        }

        // Totales esperados desde la referencia (solo CONTABILIZADA=1).
        $esperado = ['contabilizadas' => 0, 'total_votos' => 0, 'no_registradas' => 0, 'nulos' => 0];

        foreach ($this->leerCsv($csvActas) as $fila) {
            if ((int) ($fila['CONTABILIZADA'] ?? 0) !== 1) {
                continue;
            }

            $esperado['contabilizadas']++;
            $esperado['total_votos'] += (int) ($fila['TOTAL_VOTOS_CALCULADO'] ?? 0);
            $esperado['no_registradas'] += (int) ($fila['NO_REGISTRADAS'] ?? 0);
            $esperado['nulos'] += (int) ($fila['NULOS'] ?? 0);
        }

        $resumen = $corte->resumen;

        if ($resumen === null) {
            return ['concilia' => false, 'diferencias' => [['campo' => 'resumen', 'persistido' => null, 'esperado' => 'faltante']]];
        }

        $diferencias = [];

        $comparaciones = [
            'actas_contabilizadas' => [(int) $resumen->actas_contabilizadas, $esperado['contabilizadas']],
            'total_votos_c_cs' => [(int) $resumen->total_votos_c_cs, $esperado['total_votos']],
        ];

        foreach ($comparaciones as $campo => [$persistido, $valor]) {
            if ($persistido !== $valor) {
                $diferencias[] = ['campo' => $campo, 'persistido' => $persistido, 'esperado' => $valor];
            }
        }

        // Filas de control de agregados (nivel entidad) vs referencia.
        $controles = ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->where('nivel', 'entidad')
            ->whereIn('tipo_control', [ResultadoAgregado::CONTROL_NO_REGISTRADAS, ResultadoAgregado::CONTROL_NULOS, ResultadoAgregado::CONTROL_TOTAL])
            ->pluck('votos', 'tipo_control');

        $esperadoControles = [
            ResultadoAgregado::CONTROL_NO_REGISTRADAS => $esperado['no_registradas'],
            ResultadoAgregado::CONTROL_NULOS => $esperado['nulos'],
            ResultadoAgregado::CONTROL_TOTAL => $esperado['total_votos'],
        ];

        foreach ($esperadoControles as $tipo => $valor) {
            $persistido = (int) ($controles[$tipo] ?? -1);

            if ($persistido !== $valor) {
                $diferencias[] = ['campo' => 'agregado_'.$tipo, 'persistido' => $persistido, 'esperado' => $valor];
            }
        }

        return ['concilia' => $diferencias === [], 'diferencias' => $diferencias];
    }

    /**
     * Última referencia (ZIP) generada para la elección en el disk private.
     */
    public function ultimaReferencia(string $clave): ?string
    {
        $referencias = Storage::disk('private')->files('simulacion');

        $zips = array_values(array_filter(
            $referencias,
            fn (string $r): bool => str_contains($r, 'REFERENCIA_'.$clave.'_') && str_ends_with($r, '.zip'),
        ));

        if ($zips === []) {
            return null;
        }

        sort($zips);

        return (string) end($zips);
    }

    /**
     * Ejecuta un corte de prueba (atajo de simulacro).
     */
    public function ejecutarCortePrueba(Eleccion $eleccion): CortePublicacion
    {
        $this->exigirSimulacion();

        return $this->publicacion->ejecutarCorte($eleccion);
    }

    // ---------------------------------------------------------------------
    // Internos
    // ---------------------------------------------------------------------

    private function exigirSimulacion(): void
    {
        if (! config('prep.simulado', true)) {
            throw new RuntimeException(
                'Simulación deshabilitada (PREP_SIMULADO=false): los simulacros solo se ejecutan '.
                'con datos sintéticos en ambientes de desarrollo/QA/simulacro (RD-059/RD-063).',
            );
        }
    }

    /**
     * Votos deterministas por acta (fórmula sin azar, reproducible — RD-003).
     *
     * @param  list<int>  $idsOpciones
     * @return array<int, int>
     */
    private function votosPara(int $n, array $idsOpciones): array
    {
        $votos = [];

        foreach ($idsOpciones as $i => $idOpcion) {
            $votos[$idOpcion] = ($n * 7 + $i * 13) % 250;
        }

        return $votos;
    }

    /**
     * Crea un acta de simulacro idempotente por clave_acta.
     *
     * @param  array<int, int>|null  $votos
     */
    private function crearActaSimulada(
        Eleccion $eleccion,
        ?int $esperadaId,
        ?int $casillaId,
        string $claveActa,
        ?array $votos,
        ?bool $contabilizada,
        ?string $motivo,
    ): ?Acta {
        if (Acta::query()->where('clave_acta', $claveActa)->exists()) {
            return null;
        }

        return Acta::query()->create([
            'election_id' => $eleccion->id,
            'acta_esperada_id' => $esperadaId,
            'casilla_id' => $casillaId,
            'tipo_acta' => Acta::TIPO_MR,
            'clave_acta' => $claveActa,
            'estado' => match (true) {
                $contabilizada === null => Acta::ESTADO_FUERA_CATALOGO,
                $contabilizada => Acta::ESTADO_CONTABILIZADA,
                default => Acta::ESTADO_NO_CONTABILIZADA,
            },
            'origen' => 'CATD',
            'fecha_acopio' => now(),
            'contabilizada' => $contabilizada,
            'motivo_no_contabilizacion' => $motivo,
            'observaciones' => self::MARCA.' acta de simulacro',
        ]);
    }

    /**
     * @param  array<int, int>  $votos
     */
    private function crearCapturaSimulada(Acta $acta, array $votos): void
    {
        $usuarioId = Usuario::query()->where('activo', true)->orderBy('id')->value('id');

        if ($usuarioId === null) {
            throw new RuntimeException('No hay usuarios operativos activos: ejecute los seeders primero.');
        }

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $usuarioId,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => $votos, 'no_registradas' => 0, 'nulos' => 0],
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function totalDe(array $datos): int
    {
        return array_sum(array_map('intval', (array) ($datos['votos'] ?? [])))
            + (int) ($datos['no_registradas'] ?? 0)
            + (int) ($datos['nulos'] ?? 0);
    }

    /**
     * Resuelve la ruta del paquete: absoluta del sistema o relativa al disk
     * private (nunca del webroot — RD-015).
     */
    private function resolverRuta(string $ruta): string
    {
        if (str_starts_with($ruta, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $ruta) === 1) {
            return $ruta;
        }

        return Storage::disk('private')->path($ruta);
    }

    private function buscarArchivo(string $dir, string $sufijo): ?string
    {
        foreach (scandir($dir) ?: [] as $archivo) {
            if (str_contains(strtoupper($archivo), $sufijo) && str_ends_with(strtolower($archivo), '.csv')) {
                return $dir.'/'.$archivo;
            }
        }

        return null;
    }

    /**
     * Lee un CSV (UTF-8 con BOM opcional, coma, CRLF/LF) como filas
     * asociativas. Citado RFC 4180 vía str_getcsv.
     *
     * @return list<array<string, string>>
     */
    private function leerCsv(string $ruta): array
    {
        $contenido = file_get_contents($ruta);

        if ($contenido === false) {
            throw new RuntimeException("CSV ilegible: {$ruta}");
        }

        $contenido = (string) preg_replace('/^\xEF\xBB\xBF/', '', $contenido);

        $filas = [];

        foreach (preg_split('/\r\n|\r|\n/', trim($contenido)) ?: [] as $linea) {
            if (trim($linea) === '') {
                continue;
            }

            $filas[] = str_getcsv($linea, ',', '"', '');
        }

        if ($filas === []) {
            return [];
        }

        $encabezado = array_map(fn (mixed $h): string => trim((string) $h), array_shift($filas));

        return array_map(
            fn (array $fila): array => array_combine($encabezado, array_map(fn (mixed $c): string => trim((string) $c), $fila)),
            $filas,
        );
    }
}
