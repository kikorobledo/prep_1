<x-layouts::app :title="'Acta '.$acta->clave_acta.' — Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.actas.index')" icon="arrow-left" wire:navigate>
                {{ __('Actas') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1 font-mono">{{ $acta->clave_acta }}</flux:heading>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <flux:text class="text-sm">
                    {{ $acta->eleccion?->nombre }} · {{ __('tipo') }} {{ $acta->tipo_acta }}
                </flux:text>
                @include('backoffice.partials.estado-acta', ['estado' => $acta->estado])
                @if ($acta->esFueraDeCatalogo())
                    <flux:badge color="amber" size="sm">{{ __('fuera de catálogo (CP-08)') }}</flux:badge>
                @endif
            </div>
        </header>

        @include('backoffice.partials.flash')

        {{-- Identificación --}}
        <flux:card>
            <flux:heading size="lg">{{ __('Identificación') }}</flux:heading>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Casilla') }}</dt><dd class="font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Municipio') }}</dt><dd>{{ $acta->casilla?->municipio?->nombre ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Distrito') }}</dt><dd>{{ $acta->casilla?->distrito?->nombre ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Origen') }}</dt><dd>{{ $acta->origen ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Fecha acopio') }}</dt><dd>{{ $acta->fecha_acopio?->format('d-m-Y H:i') ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Lista nominal') }}</dt><dd>{{ $acta->casilla?->lista_nominal ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Cotejada') }}</dt><dd>{{ $acta->cotejada ?? __('sin informar') }}</dd></div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Contabilizada') }}</dt>
                    <dd>
                        @if ($acta->contabilizada === null)
                            <flux:text class="text-xs">{{ __('pendiente de validación') }}</flux:text>
                        @else
                            <flux:badge :color="$acta->contabilizada ? 'green' : 'red'" size="sm">
                                {{ $acta->contabilizada ? __('SÍ') : __('NO') }}
                            </flux:badge>
                            @if ($acta->motivo_no_contabilizacion)
                                <flux:text class="text-xs">({{ $acta->motivo_no_contabilizacion }})</flux:text>
                            @endif
                        @endif
                    </dd>
                </div>
                @if ($acta->ubicacion_descriptiva)
                    <div class="sm:col-span-2">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Ubicación descriptiva (fuera de catálogo)') }}</dt>
                        <dd>{{ $acta->ubicacion_descriptiva['descripcion'] ?? json_encode($acta->ubicacion_descriptiva) }}</dd>
                    </div>
                @endif
                @if ($acta->observaciones)
                    <div class="sm:col-span-2 lg:col-span-3">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Observaciones') }}</dt>
                        <dd>{{ $acta->observaciones }}</dd>
                    </div>
                @endif
            </dl>
        </flux:card>

        {{-- Cotejo (verificación) --}}
        @if (auth()->user()->segUsuario?->tienePermiso('verificacion.ejecutar'))
            <flux:card>
                <flux:heading size="lg">{{ __('Cotejo con el acta/imagen') }}</flux:heading>
                <form method="POST" action="{{ route('backoffice.actas.cotejo', $acta) }}" class="mt-3 flex items-center gap-3">
                    @csrf
                    <flux:button type="submit" name="cotejada" value="SI" variant="primary" icon="check-circle">
                        {{ __('Cotejada: SÍ') }}
                    </flux:button>
                    <flux:button type="submit" name="cotejada" value="NO" variant="danger" icon="x-circle">
                        {{ __('Cotejada: NO') }}
                    </flux:button>
                </form>
            </flux:card>
        @endif

        {{-- Imágenes --}}
        <flux:card>
            <flux:heading size="lg">{{ __('Imágenes') }}</flux:heading>
            <flux:text class="text-xs">{{ __('SHA-256 por imagen real (DB-05)') }}</flux:text>

            @if (auth()->user()->segUsuario?->tienePermiso('acopio.ejecutar'))
                <form method="POST" action="{{ route('backoffice.actas.imagen.store', $acta) }}" enctype="multipart/form-data"
                      class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <flux:input type="file" name="archivo" :label="__('Archivo (PNG/JPEG/TIFF)')" required class="w-72" />
                    <flux:select name="origen" :label="__('Origen')" class="w-44">
                        <option value="CATD">CATD</option>
                        <option value="Casilla">{{ __('Casilla') }}</option>
                        <option value="PREP_Casilla">PREP {{ __('Casilla') }}</option>
                    </flux:select>
                    <flux:input type="number" name="calidad" :label="__('Calidad (1-5)')" min="1" max="5" class="w-28" />
                    <flux:button type="submit" variant="primary" icon="photo">
                        {{ __('Registrar imagen') }}
                    </flux:button>
                </form>
            @endif

            <ul class="mt-4 space-y-2">
                @forelse ($imagenes as $imagen)
                    <li class="flex flex-wrap items-center gap-3 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                        <flux:badge size="sm" variant="subtle">v{{ $imagen->version }}</flux:badge>
                        @if ($imagen->es_principal)
                            <flux:badge color="blue" size="sm">{{ __('principal') }}</flux:badge>
                        @endif
                        <flux:text class="font-mono text-xs">{{ substr($imagen->hash_sha256, 0, 24) }}…</flux:text>
                        <flux:text class="text-xs">{{ $imagen->mime }} · {{ number_format($imagen->tamano_bytes / 1024, 1) }} KB · {{ $imagen->origen }}</flux:text>
                        <flux:link class="ms-auto" :href="route('backoffice.actas.imagen.show', [$acta, $imagen])" target="_blank" icon="eye">
                            {{ __('Ver') }}
                        </flux:link>
                    </li>
                @empty
                    <li><flux:text>{{ __('Sin imágenes registradas.') }}</flux:text></li>
                @endforelse
            </ul>
        </flux:card>

        {{-- Capturas --}}
        <flux:card>
            <flux:heading size="lg">{{ __('Capturas redundantes (CP-09)') }}</flux:heading>

            <div class="mt-3 overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Intento') }}</flux:table.column>
                        <flux:table.column>{{ __('Capturista') }}</flux:table.column>
                        <flux:table.column>{{ __('Ciega') }}</flux:table.column>
                        <flux:table.column>{{ __('Estado') }}</flux:table.column>
                        <flux:table.column>{{ __('Fecha') }}</flux:table.column>
                        @if ($veDatosCaptura)
                            <flux:table.column>{{ __('Datos') }}</flux:table.column>
                        @endif
                    </flux:table.columns>

                    <flux:table.rows>
                        @forelse ($capturas as $captura)
                            <flux:table.row :key="$captura->id">
                                <flux:table.cell class="font-medium">{{ $captura->intento }}</flux:table.cell>
                                <flux:table.cell>{{ $captura->usuario?->username ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $captura->ciega ? __('sí') : __('no') }}</flux:table.cell>
                                <flux:table.cell>{{ $captura->estado }}</flux:table.cell>
                                <flux:table.cell><flux:text class="text-xs">{{ $captura->fecha_hora?->format('d-m-Y H:i') }}</flux:text></flux:table.cell>
                                @if ($veDatosCaptura)
                                    <flux:table.cell class="font-mono text-xs">
                                        {{ json_encode($captura->datos, JSON_UNESCAPED_UNICODE) }}
                                    </flux:table.cell>
                                @endif
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="{{ $veDatosCaptura ? 6 : 5 }}">
                                    <flux:text>{{ __('Sin capturas.') }}</flux:text>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>

            @if (! $veDatosCaptura)
                <flux:text class="mt-2 text-xs">
                    {{ __('Datos de votos enmascarados por ceguedad (PTO): solo verificación/validación/auditoría los consultan.') }}
                </flux:text>
            @endif

            @if ($comparaciones->isNotEmpty())
                <flux:heading size="base" class="mt-4">{{ __('Comparaciones automáticas') }}</flux:heading>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($comparaciones as $comparacion)
                        <li class="flex flex-wrap items-center gap-2">
                            <flux:badge :color="$comparacion->iguales() ? 'green' : 'red'" size="sm">
                                {{ $comparacion->resultado }}
                            </flux:badge>
                            <flux:text class="text-sm">
                                {{ __('Captura') }} {{ $comparacion->capturaA?->intento }} vs {{ $comparacion->capturaB?->intento }}
                            </flux:text>
                            @if (! $comparacion->iguales() && isset($comparacion->detalles['diferencias']))
                                <flux:text class="text-xs">({{ count($comparacion->detalles['diferencias']) }} {{ __('campo(s) con diferencia') }})</flux:text>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </flux:card>

        {{-- Cadena de custodia (timeline Pro) --}}
        <flux:card>
            <flux:heading size="lg">{{ __('Cadena de custodia') }}</flux:heading>
            <flux:text class="text-xs">{{ __('Append-only con hash encadenado (D-06/RD-070)') }}</flux:text>

            <div class="mt-4">
                <flux:timeline>
                    @forelse ($eventos as $evento)
                        <flux:timeline.item status="complete">
                            <flux:timeline.content>
                                <div class="flex flex-wrap items-baseline gap-2">
                                    <flux:text class="font-mono text-xs">{{ $evento->fecha_hora?->format('d-m-Y H:i:s') }}</flux:text>
                                    <flux:badge size="sm" variant="subtle">{{ $evento->evento }}</flux:badge>
                                    <flux:text class="text-xs">{{ $evento->actor_tipo }}{{ $evento->actor_id ? '#'.$evento->actor_id : '' }}</flux:text>
                                    @if (($evento->detalle['motivo'] ?? null))
                                        <flux:text class="text-xs">{{ $evento->detalle['motivo'] }}</flux:text>
                                    @endif
                                    @if ($evento->hash_evento)
                                        <flux:text class="font-mono text-[10px]">{{ substr($evento->hash_evento, 0, 12) }}…</flux:text>
                                    @endif
                                </div>
                            </flux:timeline.content>
                        </flux:timeline.item>
                    @empty
                        <flux:timeline.item>
                            <flux:timeline.content>
                                <flux:text>{{ __('Sin eventos.') }}</flux:text>
                            </flux:timeline.content>
                        </flux:timeline.item>
                    @endforelse
                </flux:timeline>
            </div>
        </flux:card>

        {{-- Incidencias --}}
        <flux:card>
            <flux:heading size="lg">{{ __('Incidencias') }}</flux:heading>

            @if (auth()->user()->segUsuario?->tienePermiso('actas.consultar'))
                <form method="POST" action="{{ route('backoffice.incidencias.store') }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                    @csrf
                    <input type="hidden" name="acta_id" value="{{ $acta->id }}">
                    <flux:select name="tipo" :label="__('Tipo')" required>
                        @foreach (\App\Modules\Actas\Models\Incidencia::TIPOS as $tipo)
                            <option value="{{ $tipo }}">{{ $tipo }}</option>
                        @endforeach
                    </flux:select>
                    <flux:input name="descripcion" :label="__('Descripción')" required maxlength="2000" class="sm:col-span-2" />
                    <div class="sm:col-span-3">
                        <flux:button type="submit" variant="outline" icon="exclamation-triangle">
                            {{ __('Reportar incidencia') }}
                        </flux:button>
                    </div>
                </form>
            @endif

            <ul class="mt-4 space-y-2">
                @forelse ($incidencias as $incidencia)
                    <li class="rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge size="sm" variant="subtle">{{ $incidencia->tipo }}</flux:badge>
                            <flux:badge :color="$incidencia->estado === 'resuelta' ? 'green' : 'amber'" size="sm">
                                {{ $incidencia->estado }}
                            </flux:badge>
                            <flux:text class="text-xs">{{ $incidencia->fecha_reporte?->format('d-m-Y H:i') }}</flux:text>
                        </div>
                        <p class="mt-1">{{ $incidencia->descripcion }}</p>
                    </li>
                @empty
                    <li><flux:text>{{ __('Sin incidencias.') }}</flux:text></li>
                @endforelse
            </ul>
        </flux:card>
    </div>
</x-layouts::app>
