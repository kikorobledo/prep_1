<x-layouts::app title="Validación — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.dashboard')" icon="arrow-left" wire:navigate>
                {{ __('Backoffice') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1">{{ __('Actas en validación') }}</flux:heading>
            <flux:subheading>
                {{ __('Discrepancias de captura remitidas a validación: cotejo con el acta/imagen y tipificación (la validación') }}
                <strong>{{ __('nunca') }}</strong>
                {{ __('altera el contenido del acta — CP-08).') }}
            </flux:subheading>
        </header>

        @include('backoffice.partials.flash')

        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Clave acta') }}</flux:table.column>
                    <flux:table.column>{{ __('Elección') }}</flux:table.column>
                    <flux:table.column>{{ __('Casilla') }}</flux:table.column>
                    <flux:table.column>{{ __('Observaciones') }}</flux:table.column>
                    <flux:table.column align="end"></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($actas as $acta)
                        <flux:table.row :key="$acta->id">
                            <flux:table.cell class="font-mono text-xs">{{ $acta->clave_acta }}</flux:table.cell>
                            <flux:table.cell>{{ $acta->eleccion?->clave ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:text class="max-w-xs truncate text-xs">{{ $acta->observaciones ?? '—' }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="primary" icon="clipboard-document-check" :href="route('backoffice.validacion.detalle', $acta)" wire:navigate>
                                    {{ __('Cotejar y resolver') }}
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5">
                                <flux:text class="py-4 text-center">{{ __('No hay actas en validación.') }}</flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </div>
</x-layouts::app>
