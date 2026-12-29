<x-layouts::app title="Incidencias — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.dashboard')" icon="arrow-left" wire:navigate>
                {{ __('Backoffice') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1">{{ __('Incidencias operativas') }}</flux:heading>
            <flux:subheading>
                {{ __('Supuestos no regular del acta (plan §2.2, Anexo 13 RE num. 31): paquete no entregado, casilla no instalada, divergencia letra-número, imagen dañada, etc.') }}
            </flux:subheading>
        </header>

        @include('backoffice.partials.flash')

        @if (auth()->user()->segUsuario?->tienePermiso('actas.consultar'))
            <form method="POST" action="{{ route('backoffice.incidencias.store') }}">
                <flux:card class="grid max-w-4xl gap-3 sm:grid-cols-4">
                    @csrf
                    <flux:input type="number" name="acta_id" :label="__('Acta (opcional)')" min="1" placeholder="id" />
                    <flux:select name="tipo" :label="__('Tipo')" required>
                        @foreach ($tipos as $tipo)
                            <option value="{{ $tipo }}">{{ $tipo }}</option>
                        @endforeach
                    </flux:select>
                    <flux:input name="descripcion" :label="__('Descripción')" required maxlength="2000" class="sm:col-span-2" />
                    <div class="sm:col-span-4">
                        <flux:button type="submit" variant="primary" icon="exclamation-triangle">
                            {{ __('Reportar') }}
                        </flux:button>
                    </div>
                </flux:card>
            </form>
        @endif

        <form method="GET" class="flex items-end gap-3">
            <flux:select name="estado" :label="__('Estado')" placeholder="{{ __('Todas') }}" class="w-48">
                <option value="abierta" @selected(request('estado') === 'abierta')>{{ __('abierta') }}</option>
                <option value="en_proceso" @selected(request('estado') === 'en_proceso')>{{ __('en_proceso') }}</option>
                <option value="resuelta" @selected(request('estado') === 'resuelta')>{{ __('resuelta') }}</option>
            </flux:select>
            <flux:button type="submit" variant="outline" icon="funnel">{{ __('Filtrar') }}</flux:button>
        </form>

        <div class="space-y-3">
            @forelse ($incidencias as $incidencia)
                <flux:card>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <flux:badge size="sm" variant="subtle">#{{ $incidencia->id }}</flux:badge>
                        <flux:badge size="sm" variant="subtle">{{ $incidencia->tipo }}</flux:badge>
                        <flux:badge :color="$incidencia->estado === 'resuelta' ? 'green' : 'amber'" size="sm">
                            {{ $incidencia->estado }}
                        </flux:badge>
                        @if ($incidencia->acta)
                            <flux:link :href="route('backoffice.actas.detalle', $incidencia->acta)" class="font-mono text-xs" wire:navigate>
                                {{ $incidencia->acta->clave_acta }}
                            </flux:link>
                        @endif
                        <flux:text class="ms-auto text-xs">
                            {{ __('reportó') }} {{ $incidencia->reportadoPor?->username ?? '—' }} · {{ $incidencia->fecha_reporte?->format('d-m-Y H:i') }}
                            @if ($incidencia->resuelta_por)
                                · {{ __('resolvió') }} {{ $incidencia->resueltaPor?->username }}
                            @endif
                        </flux:text>
                    </div>
                    <p class="mt-2 text-sm">{{ $incidencia->descripcion }}</p>
                    @if ($incidencia->estado !== 'resuelta' && auth()->user()->segUsuario?->tienePermiso('acopio.ejecutar'))
                        <form method="POST" action="{{ route('backoffice.incidencias.resolver', $incidencia) }}" class="mt-2">
                            @csrf
                            <flux:button type="submit" size="sm" variant="outline" icon="check-circle">
                                {{ __('Marcar resuelta') }}
                            </flux:button>
                        </form>
                    @endif
                </flux:card>
            @empty
                <flux:text>{{ __('Sin incidencias.') }}</flux:text>
            @endforelse
        </div>

        <flux:pagination :paginator="$incidencias" />
    </div>
</x-layouts::app>
