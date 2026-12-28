<x-layouts::app :title="'Acta '.$acta->clave_acta.' — Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.actas.index') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Actas</a>
            <h1 class="mt-1 font-mono text-xl font-semibold text-neutral-900 dark:text-white">{{ $acta->clave_acta }}</h1>
            <p class="mt-1 text-sm text-neutral-500">
                {{ $acta->eleccion?->nombre }} · tipo {{ $acta->tipo_acta }} ·
                <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs dark:bg-neutral-700">{{ $acta->estado }}</span>
                @if ($acta->esFueraDeCatalogo())
                    <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-200">fuera de catálogo (CP-08)</span>
                @endif
            </p>
        </header>

        @include('backoffice.partials.flash')

        {{-- Identificación --}}
        <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <h2 class="mb-3 font-medium text-neutral-900 dark:text-white">Identificación</h2>
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div><dt class="text-neutral-500">Casilla</dt><dd class="font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Municipio</dt><dd>{{ $acta->casilla?->municipio?->nombre ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Distrito</dt><dd>{{ $acta->casilla?->distrito?->nombre ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Origen</dt><dd>{{ $acta->origen ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Fecha acopio</dt><dd>{{ $acta->fecha_acopio?->format('d-m-Y H:i') ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Lista nominal</dt><dd>{{ $acta->casilla?->lista_nominal ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Cotejada</dt><dd>{{ $acta->cotejada ?? 'sin informar' }}</dd></div>
                <div>
                    <dt class="text-neutral-500">Contabilizada</dt>
                    <dd>
                        @if ($acta->contabilizada === null)
                            <span class="text-neutral-400">pendiente de validación</span>
                        @else
                            <strong class="{{ $acta->contabilizada ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300' }}">
                                {{ $acta->contabilizada ? 'SÍ' : 'NO' }}
                            </strong>
                            @if ($acta->motivo_no_contabilizacion)
                                <span class="text-xs text-neutral-500">({{ $acta->motivo_no_contabilizacion }})</span>
                            @endif
                        @endif
                    </dd>
                </div>
                @if ($acta->ubicacion_descriptiva)
                    <div class="sm:col-span-2">
                        <dt class="text-neutral-500">Ubicación descriptiva (fuera de catálogo)</dt>
                        <dd>{{ $acta->ubicacion_descriptiva['descripcion'] ?? json_encode($acta->ubicacion_descriptiva) }}</dd>
                    </div>
                @endif
                @if ($acta->observaciones)
                    <div class="sm:col-span-2 lg:col-span-3">
                        <dt class="text-neutral-500">Observaciones</dt>
                        <dd>{{ $acta->observaciones }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        {{-- Cotejo (verificación) --}}
        @if (auth()->user()->segUsuario?->tienePermiso('verificacion.ejecutar'))
            <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
                <h2 class="mb-3 font-medium text-neutral-900 dark:text-white">Cotejo con el acta/imagen</h2>
                <form method="POST" action="{{ route('backoffice.actas.cotejo', $acta) }}" class="flex items-center gap-3">
                    @csrf
                    <button name="cotejada" value="SI" class="rounded-lg bg-green-700 px-4 py-2 text-sm font-medium text-white hover:bg-green-600">Cotejada: SÍ</button>
                    <button name="cotejada" value="NO" class="rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-600">Cotejada: NO</button>
                </form>
            </section>
        @endif

        {{-- Imágenes --}}
        <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <h2 class="mb-3 font-medium text-neutral-900 dark:text-white">Imágenes (SHA-256 por imagen — DB-05)</h2>

            @if (auth()->user()->segUsuario?->tienePermiso('acopio.ejecutar'))
                <form method="POST" action="{{ route('backoffice.actas.imagen.store', $acta) }}" enctype="multipart/form-data" class="mb-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label class="mb-1 block text-xs font-medium text-neutral-500">Archivo (PNG/JPEG/TIFF)</label>
                        <input type="file" name="archivo" required class="block text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-neutral-500">Origen</label>
                        <select name="origen" class="rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                            <option value="CATD">CATD</option>
                            <option value="Casilla">Casilla</option>
                            <option value="PREP_Casilla">PREP Casilla</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-neutral-500">Calidad (1-5)</label>
                        <input type="number" name="calidad" min="1" max="5" class="w-20 rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                    </div>
                    <button class="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                        Registrar imagen
                    </button>
                </form>
            @endif

            <ul class="space-y-2 text-sm">
                @forelse ($imagenes as $imagen)
                    <li class="flex flex-wrap items-center gap-3 rounded-lg border border-neutral-200 px-3 py-2 dark:border-neutral-700">
                        <span class="font-medium">v{{ $imagen->version }}</span>
                        @if ($imagen->es_principal)
                            <span class="rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-medium text-blue-800 dark:bg-blue-900 dark:text-blue-200">principal</span>
                        @endif
                        <span class="font-mono text-xs text-neutral-500">{{ substr($imagen->hash_sha256, 0, 24) }}…</span>
                        <span class="text-xs text-neutral-500">{{ $imagen->mime }} · {{ number_format($imagen->tamano_bytes / 1024, 1) }} KB · {{ $imagen->origen }}</span>
                        <a href="{{ route('backoffice.actas.imagen.show', [$acta, $imagen]) }}" target="_blank"
                           class="ml-auto text-blue-700 hover:underline dark:text-blue-300">Ver</a>
                    </li>
                @empty
                    <li class="text-neutral-500">Sin imágenes registradas.</li>
                @endforelse
            </ul>
        </section>

        {{-- Capturas --}}
        <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <h2 class="mb-3 font-medium text-neutral-900 dark:text-white">Capturas redundantes (CP-09)</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-neutral-500">
                        <tr>
                            <th class="px-3 py-2">Intento</th>
                            <th class="px-3 py-2">Capturista</th>
                            <th class="px-3 py-2">Ciega</th>
                            <th class="px-3 py-2">Estado</th>
                            <th class="px-3 py-2">Fecha</th>
                            @if ($veDatosCaptura)
                                <th class="px-3 py-2">Datos</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                        @forelse ($capturas as $captura)
                            <tr>
                                <td class="px-3 py-2 font-medium">{{ $captura->intento }}</td>
                                <td class="px-3 py-2">{{ $captura->usuario?->username ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $captura->ciega ? 'sí' : 'no' }}</td>
                                <td class="px-3 py-2">{{ $captura->estado }}</td>
                                <td class="px-3 py-2 text-xs text-neutral-500">{{ $captura->fecha_hora?->format('d-m-Y H:i') }}</td>
                                @if ($veDatosCaptura)
                                    <td class="px-3 py-2 font-mono text-xs">
                                        {{ json_encode($captura->datos, JSON_UNESCAPED_UNICODE) }}
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $veDatosCaptura ? 6 : 5 }}" class="px-3 py-4 text-neutral-500">Sin capturas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (! $veDatosCaptura)
                <p class="mt-2 text-xs text-neutral-400">Datos de votos enmascarados por ceguedad (PTO): solo verificación/validación/auditoría los consultan.</p>
            @endif

            @if ($comparaciones->isNotEmpty())
                <h3 class="mb-2 mt-4 text-sm font-medium">Comparaciones automáticas</h3>
                <ul class="space-y-1 text-sm">
                    @foreach ($comparaciones as $comparacion)
                        <li class="{{ $comparacion->iguales() ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300' }}">
                            Captura {{ $comparacion->capturaA?->intento }} vs {{ $comparacion->capturaB?->intento }}:
                            <strong>{{ $comparacion->resultado }}</strong>
                            @if (! $comparacion->iguales() && isset($comparacion->detalles['diferencias']))
                                <span class="text-xs text-neutral-500">({{ count($comparacion->detalles['diferencias']) }} campo(s) con diferencia)</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Cadena de custodia --}}
        <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <h2 class="mb-3 font-medium text-neutral-900 dark:text-white">Cadena de custodia (append-only)</h2>
            <ol class="space-y-2 text-sm">
                @forelse ($eventos as $evento)
                    <li class="flex flex-wrap items-baseline gap-2 border-l-2 border-neutral-300 pl-3 dark:border-neutral-600">
                        <span class="font-mono text-xs text-neutral-400">{{ $evento->fecha_hora?->format('d-m-Y H:i:s') }}</span>
                        <span class="rounded bg-neutral-100 px-1.5 py-0.5 text-xs font-medium dark:bg-neutral-700">{{ $evento->evento }}</span>
                        <span class="text-xs text-neutral-500">{{ $evento->actor_tipo }}{{ $evento->actor_id ? '#'.$evento->actor_id : '' }}</span>
                        @if (($evento->detalle['motivo'] ?? null))
                            <span class="text-xs text-neutral-400">{{ $evento->detalle['motivo'] }}</span>
                        @endif
                        @if ($evento->hash_evento)
                            <span class="font-mono text-[10px] text-neutral-300 dark:text-neutral-600">{{ substr($evento->hash_evento, 0, 12) }}…</span>
                        @endif
                    </li>
                @empty
                    <li class="text-neutral-500">Sin eventos.</li>
                @endforelse
            </ol>
        </section>

        {{-- Incidencias --}}
        <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <h2 class="mb-3 font-medium text-neutral-900 dark:text-white">Incidencias</h2>

            @if (auth()->user()->segUsuario?->tienePermiso('actas.consultar'))
                <form method="POST" action="{{ route('backoffice.incidencias.store') }}" class="mb-4 grid gap-3 sm:grid-cols-3">
                    @csrf
                    <input type="hidden" name="acta_id" value="{{ $acta->id }}">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-neutral-500">Tipo</label>
                        <select name="tipo" required class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                            @foreach (\App\Modules\Actas\Models\Incidencia::TIPOS as $tipo)
                                <option value="{{ $tipo }}">{{ $tipo }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-neutral-500">Descripción</label>
                        <input type="text" name="descripcion" required maxlength="2000" class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                    </div>
                    <div class="sm:col-span-3">
                        <button class="rounded-lg border border-neutral-300 px-4 py-2 text-sm hover:bg-neutral-100 dark:border-neutral-600 dark:hover:bg-neutral-800">
                            Reportar incidencia
                        </button>
                    </div>
                </form>
            @endif

            <ul class="space-y-2 text-sm">
                @forelse ($incidencias as $incidencia)
                    <li class="rounded-lg border border-neutral-200 px-3 py-2 dark:border-neutral-700">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded bg-neutral-100 px-1.5 py-0.5 text-xs font-medium dark:bg-neutral-700">{{ $incidencia->tipo }}</span>
                            <span class="text-xs {{ $incidencia->estado === 'resuelta' ? 'text-green-700 dark:text-green-300' : 'text-amber-700 dark:text-amber-300' }}">{{ $incidencia->estado }}</span>
                            <span class="text-xs text-neutral-400">{{ $incidencia->fecha_reporte?->format('d-m-Y H:i') }}</span>
                        </div>
                        <p class="mt-1">{{ $incidencia->descripcion }}</p>
                    </li>
                @empty
                    <li class="text-neutral-500">Sin incidencias.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts::app>