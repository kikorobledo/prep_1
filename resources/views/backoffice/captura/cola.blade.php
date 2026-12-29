<x-layouts::app title="Captura — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.dashboard')" icon="arrow-left" wire:navigate>
                {{ __('Backoffice') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1">{{ __('Cola de captura') }}</flux:heading>
            <flux:subheading>
                {{ __('Captura redundante (PTO/CP-09): los intentos 2 y 3 son') }} <strong>{{ __('ciegos') }}</strong>
                {{ __('— el formulario nunca muestra capturas previas ni puede repetir al capturista del intento anterior (trigger en BD como última línea).') }}
            </flux:subheading>
        </header>

        @include('backoffice.partials.flash')

        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Clave acta') }}</flux:table.column>
                    <flux:table.column>{{ __('Elección') }}</flux:table.column>
                    <flux:table.column>{{ __('Casilla') }}</flux:table.column>
                    <flux:table.column>{{ __('Estado') }}</flux:table.column>
                    <flux:table.column>{{ __('Intento') }}</flux:table.column>
                    <flux:table.column align="end"></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($actas as $acta)
                        <flux:table.row :key="$acta->id">
                            <flux:table.cell class="font-mono text-xs">{{ $acta->clave_acta }}</flux:table.cell>
                            <flux:table.cell>{{ $acta->eleccion?->clave ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</flux:table.cell>
                            <flux:table.cell>
                                @include('backoffice.partials.estado-acta', ['estado' => $acta->estado])
                            </flux:table.cell>
                            <flux:table.cell class="font-medium">{{ $intentos[$acta->id] ?? '?' }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="primary" icon="pencil-square" :href="route('backoffice.captura.formulario', $acta)" wire:navigate>
                                    {{ __('Capturar') }}
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6">
                                <flux:text class="py-4 text-center">
                                    {{ __('No hay actas capturables por usted en este momento.') }}
                                </flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </div>
</x-layouts::app>
