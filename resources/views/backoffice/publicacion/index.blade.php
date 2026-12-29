<x-layouts::app title="Publicación — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.dashboard')" icon="arrow-left" wire:navigate>
                {{ __('Backoffice') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1">{{ __('Publicación y cortes') }}</flux:heading>
            <flux:subheading>
                {{ __('Pipeline de publicación: snapshots inmutables, agregados con regla CONTABILIZADA=1, paquete Formato 18.5 con hashes SHA-256 y API pública de solo lectura. La publicación es inmutable: toda corrección exige un nuevo corte versionado (CP-10).') }}
            </flux:subheading>
        </header>

        @include('backoffice.partials.flash')

        @if (config('prep.simulado'))
            <flux:callout color="amber" icon="beaker" heading="{{ __('[SIMULADO] Ambiente de desarrollo/QA') }}">
                {{ __('Datos sintéticos (RD-059/RD-063). Los paquetes generados llevan marca visible y NO deben usarse como resultados oficiales.') }}
            </flux:callout>
        @endif

        @if (auth()->user()->segUsuario?->tienePermiso('publicacion.ejecutar'))
            <form method="POST" action="{{ route('backoffice.publicacion.generar') }}">
                <flux:card class="flex max-w-4xl flex-wrap items-end gap-3">
                    @csrf
                    <flux:select name="eleccion" :label="__('Elección')" required class="w-72">
                        @foreach ($elecciones as $eleccion)
                            <option value="{{ $eleccion->clave }}">{{ $eleccion->clave }} — {{ $eleccion->nombre }}</option>
                        @endforeach
                    </flux:select>

                    <flux:button type="submit" variant="primary" icon="rocket-launch">
                        {{ __('Generar corte') }}
                    </flux:button>

                    <flux:text class="text-xs">
                        {{ __('En jornada el scheduler genera cortes cada 20 min (≥3/hora, PTO) si') }}
                        <code>PREP_PROGRAMAR_CORTES</code> {{ __('está activo.') }}
                    </flux:text>
                </flux:card>
            </form>
        @endif

        @forelse ($cortesPorEleccion as $clave => $cortes)
            <section class="space-y-3">
                <flux:heading size="lg">
                    {{ $cortes->first()->eleccion->nombre }}
                    <flux:text class="text-sm font-normal">({{ $clave }})</flux:text>
                </flux:heading>

                @foreach ($cortes as $corte)
                    @php
                        $colorEstado = match ($corte->estado) {
                            \App\Modules\Publicacion\Models\CortePublicacion::ESTADO_PUBLICADO => 'green',
                            \App\Modules\Publicacion\Models\CortePublicacion::ESTADO_GENERANDO => 'amber',
                            default => 'zinc',
                        };
                    @endphp

                    <flux:card>
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <flux:badge size="sm" variant="subtle">{{ __('Corte') }} #{{ $corte->numero_corte }}</flux:badge>
                            <flux:heading size="base" class="font-medium">{{ $corte->etiqueta }}</flux:heading>
                            <flux:text class="text-zinc-400">{{ $corte->fecha_hora }}</flux:text>
                            <flux:badge :color="$colorEstado" size="sm">{{ $corte->estado }}</flux:badge>
                            @if ($corte->hash_paquete)
                                <flux:text class="text-xs" title="{{ __('Hash del paquete (ZIP)') }}">sha256:{{ substr($corte->hash_paquete, 0, 24) }}…</flux:text>
                            @endif

                            @if (auth()->user()->segUsuario?->tienePermiso('publicacion.ejecutar'))
                                <form method="POST" action="{{ route('backoffice.publicacion.conciliar', $corte) }}" class="ms-auto">
                                    @csrf
                                    <flux:button type="submit" size="sm" variant="outline" icon="scale">
                                        {{ __('Conciliar') }}
                                    </flux:button>
                                </form>
                            @endif
                        </div>

                        @if ($corte->resumen)
                            <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 text-xs text-zinc-500 sm:grid-cols-4 dark:text-zinc-400">
                                <div>{{ __('Actas registradas') }}: <strong>{{ $corte->resumen->actas_registradas }}</strong> / {{ $corte->resumen->actas_esperadas }}</div>
                                <div>{{ __('Contabilizadas') }}: <strong>{{ $corte->resumen->actas_contabilizadas }}</strong> ({{ $corte->resumen->porcentaje_contabilizadas }}%)</div>
                                <div>{{ __('Votos C_CS') }}: <strong>{{ number_format($corte->resumen->total_votos_c_cs, 0, ',', '.') }}</strong></div>
                                <div>{{ __('Participación') }}: <strong>{{ $corte->resumen->porcentaje_participacion }}%</strong></div>
                                @if ($corte->eleccion->clave === \App\Modules\Catalogos\Models\Eleccion::DIPUTACIONES)
                                    <div>MR: {{ number_format($corte->resumen->total_votos_mr, 0, ',', '.') }} · RP: {{ number_format($corte->resumen->total_votos_rp, 0, ',', '.') }}</div>
                                @endif
                                <div>{{ __('Fuera de catálogo') }}: {{ $corte->resumen->actas_fuera_catalogo }}</div>
                                <div>{{ __('No contabilizadas') }}: {{ $corte->resumen->actas_no_contabilizadas }}</div>
                            </dl>
                        @endif

                        @if ($corte->archivos->isNotEmpty())
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($corte->archivos as $archivo)
                                    <flux:button
                                        :href="route('backoffice.publicacion.descargar', $archivo)"
                                        size="sm"
                                        variant="outline"
                                        icon="arrow-down-tray"
                                        :title="'sha256: '.$archivo->hash_sha256.' ('.number_format($archivo->tamano_bytes / 1024, 1).' KiB)'"
                                    >
                                        {{ $archivo->nombre_oficial }}
                                    </flux:button>
                                @endforeach
                            </div>
                        @endif
                    </flux:card>
                @endforeach
            </section>
        @empty
            <flux:text>{{ __('Aún no hay cortes de publicación. Genera el primero con el formulario de arriba.') }}</flux:text>
        @endforelse
    </div>
</x-layouts::app>
