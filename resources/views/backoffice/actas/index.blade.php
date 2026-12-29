<x-layouts::app title="Actas — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="xl">Actas PREP</flux:heading>
                <flux:subheading>
                    Ciclo de vida de las actas: acopio → digitalización → captura → verificación → validación → publicación.
                </flux:subheading>
            </div>

            @if (auth()->user()->segUsuario?->tienePermiso('acopio.ejecutar'))
                <flux:button variant="primary" icon="archive-box" :href="route('backoffice.acopio.formulario')" wire:navigate>
                    {{ __('Recibir acta (acopio CATD)') }}
                </flux:button>
            @endif
        </header>

        @include('backoffice.partials.flash')

        <form method="GET" class="flex flex-wrap items-end gap-3">
            <flux:select name="eleccion" :label="__('Elección')" placeholder="{{ __('Todas') }}" class="w-56">
                @foreach ($elecciones as $eleccion)
                    <option value="{{ $eleccion->id }}" @selected(request('eleccion') == $eleccion->id)>{{ $eleccion->nombre }}</option>
                @endforeach
            </flux:select>

            <flux:select name="estado" :label="__('Estado')" placeholder="{{ __('Todos') }}" class="w-56">
                @foreach ($estados as $estado)
                    <option value="{{ $estado }}" @selected(request('estado') === $estado)>{{ $estado }}</option>
                @endforeach
            </flux:select>

            <flux:button type="submit" variant="outline" icon="funnel">
                {{ __('Filtrar') }}
            </flux:button>
        </form>

        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Clave acta') }}</flux:table.column>
                    <flux:table.column>{{ __('Elección') }}</flux:table.column>
                    <flux:table.column>{{ __('Casilla') }}</flux:table.column>
                    <flux:table.column>{{ __('Tipo') }}</flux:table.column>
                    <flux:table.column>{{ __('Estado') }}</flux:table.column>
                    <flux:table.column>{{ __('Contabilizada') }}</flux:table.column>
                    <flux:table.column>{{ __('Acopio') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($actas as $acta)
                        <flux:table.row :key="$acta->id">
                            <flux:table.cell>
                                <flux:link :href="route('backoffice.actas.detalle', $acta)" class="font-mono text-xs">
                                    {{ $acta->clave_acta }}
                                </flux:link>

                                @if ($acta->esFueraDeCatalogo())
                                    <flux:badge color="amber" size="sm" class="ms-1">{{ __('fuera de catálogo') }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $acta->eleccion?->clave }}</flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $acta->tipo_acta }}</flux:table.cell>
                            <flux:table.cell>
                                @include('backoffice.partials.estado-acta', ['estado' => $acta->estado])
                            </flux:table.cell>
                            <flux:table.cell>
                                @if ($acta->contabilizada === null)
                                    <flux:text class="text-xs">{{ __('pendiente') }}</flux:text>
                                @else
                                    <flux:badge :color="$acta->contabilizada ? 'green' : 'red'" size="sm">
                                        {{ $acta->contabilizada ? __('SÍ') : __('NO') }}
                                    </flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:text class="text-xs">{{ $acta->fecha_acopio?->format('d-m-Y H:i') ?? '—' }}</flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="7">
                                <flux:text class="py-4 text-center">
                                    {{ __('Sin actas. Reciba la primera con «Recibir acta (acopio CATD)».') }}
                                </flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <flux:pagination :paginator="$actas" />
    </div>
</x-layouts::app>
