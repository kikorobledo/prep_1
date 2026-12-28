<x-layouts::app title="Publicación — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.dashboard') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Backoffice</a>
            <h1 class="mt-1 text-2xl font-semibold text-neutral-900 dark:text-white">Publicación y cortes</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Pipeline de publicación (Fase 3, Gate 3): snapshots inmutables, agregados con regla CONTABILIZADA=1,
                paquete Formato 18.5 con hashes SHA-256 y API pública de solo lectura. La publicación es inmutable:
                toda corrección exige un nuevo corte versionado (CP-10).
            </p>
        </header>

        @include('backoffice.partials.flash')

        @if (config('prep.simulado'))
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">
                <strong>[SIMULADO]</strong> Ambiente de desarrollo/QA con datos sintéticos (RD-059/RD-063).
                Los paquetes generados llevan marca visible y NO deben usarse como resultados oficiales.
            </div>
        @endif

        @if (auth()->user()->segUsuario?->tienePermiso('publicacion.ejecutar'))
            <form method="POST" action="{{ route('backoffice.publicacion.generar') }}"
                  class="flex max-w-4xl items-end gap-3 rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-medium text-neutral-500">Elección</label>
                    <select name="eleccion" required class="rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                        @foreach ($elecciones as $eleccion)
                            <option value="{{ $eleccion->clave }}">{{ $eleccion->clave }} — {{ $eleccion->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                    Generar corte
                </button>
                <p class="text-xs text-neutral-400">
                    En jornada el scheduler genera cortes cada 20 min (≥3/hora, PTO) si
                    <code>PREP_PROGRAMAR_CORTES</code> está activo.
                </p>
            </form>
        @endif

        @forelse ($cortesPorEleccion as $clave => $cortes)
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-neutral-900 dark:text-white">
                    {{ $cortes->first()->eleccion->nombre }} <span class="text-sm font-normal text-neutral-400">({{ $clave }})</span>
                </h2>

                @foreach ($cortes as $corte)
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="rounded bg-neutral-100 px-2 py-0.5 text-xs font-medium dark:bg-neutral-700">Corte #{{ $corte->numero_corte }}</span>
                            <span class="font-medium text-neutral-900 dark:text-white">{{ $corte->etiqueta }}</span>
                            <span class="text-neutral-400">{{ $corte->fecha_hora }}</span>
                            @if ($corte->estado === \App\Modules\Publicacion\Models\CortePublicacion::ESTADO_PUBLICADO)
                                <span class="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900 dark:text-green-200">publicado</span>
                            @elseif ($corte->estado === \App\Modules\Publicacion\Models\CortePublicacion::ESTADO_GENERANDO)
                                <span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-200">generando</span>
                            @else
                                <span class="rounded bg-neutral-100 px-2 py-0.5 text-xs font-medium dark:bg-neutral-700">{{ $corte->estado }}</span>
                            @endif
                            @if ($corte->hash_paquete)
                                <code class="text-xs text-neutral-400" title="Hash del paquete (ZIP)">sha256:{{ substr($corte->hash_paquete, 0, 24) }}…</code>
                            @endif

                            @if (auth()->user()->segUsuario?->tienePermiso('publicacion.ejecutar'))
                                <form method="POST" action="{{ route('backoffice.publicacion.conciliar', $corte) }}" class="ml-auto">
                                    @csrf
                                    <button class="rounded-lg border border-neutral-300 px-3 py-1 text-xs hover:bg-neutral-100 dark:border-neutral-600 dark:hover:bg-neutral-800">
                                        Conciliar
                                    </button>
                                </form>
                            @endif
                        </div>

                        @if ($corte->resumen)
                            <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 text-xs text-neutral-500 sm:grid-cols-4 dark:text-neutral-400">
                                <div>Actas registradas: <span class="font-medium text-neutral-900 dark:text-white">{{ $corte->resumen->actas_registradas }}</span> / {{ $corte->resumen->actas_esperadas }}</div>
                                <div>Contabilizadas: <span class="font-medium text-neutral-900 dark:text-white">{{ $corte->resumen->actas_contabilizadas }}</span> ({{ $corte->resumen->porcentaje_contabilizadas }}%)</div>
                                <div>Votos C_CS: <span class="font-medium text-neutral-900 dark:text-white">{{ number_format($corte->resumen->total_votos_c_cs, 0, ',', '.') }}</span></div>
                                <div>Participación: <span class="font-medium text-neutral-900 dark:text-white">{{ $corte->resumen->porcentaje_participacion }}%</span></div>
                                @if ($corte->eleccion->clave === \App\Modules\Catalogos\Models\Eleccion::DIPUTACIONES)
                                    <div>MR: {{ number_format($corte->resumen->total_votos_mr, 0, ',', '.') }} · RP: {{ number_format($corte->resumen->total_votos_rp, 0, ',', '.') }}</div>
                                @endif
                                <div>Fuera de catálogo: {{ $corte->resumen->actas_fuera_catalogo }}</div>
                                <div>No contabilizadas: {{ $corte->resumen->actas_no_contabilizadas }}</div>
                            </dl>
                        @endif

                        @if ($corte->archivos->isNotEmpty())
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($corte->archivos as $archivo)
                                    <a href="{{ route('backoffice.publicacion.descargar', $archivo) }}"
                                       class="rounded-lg border border-neutral-300 px-3 py-1 text-xs hover:bg-neutral-100 dark:border-neutral-600 dark:hover:bg-neutral-800"
                                       title="sha256: {{ $archivo->hash_sha256 }} ({{ number_format($archivo->tamano_bytes / 1024, 1) }} KiB)">
                                        ⬇ {{ $archivo->nombre_oficial }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </section>
        @empty
            <p class="text-sm text-neutral-500">Aún no hay cortes de publicación. Genera el primero con el formulario de arriba.</p>
        @endforelse
    </div>
</x-layouts::app>