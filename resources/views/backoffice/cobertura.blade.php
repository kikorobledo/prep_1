<x-layouts::app title="Cobertura territorial — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="xl">{{ __('Cobertura territorial') }}</flux:heading>
                <flux:subheading>
                    {{ __('Gate previo a publicación (D-09): todo municipio del catálogo debe tener casillas. Previene el hallazgo CHERÁN (H-02/DB-01).') }}
                </flux:subheading>
            </div>

            @if ($consistente)
                <flux:badge color="green" icon="check-circle">{{ __('Cobertura consistente') }}</flux:badge>
            @else
                <flux:badge color="red" icon="x-circle">{{ __('Cobertura inconsistente') }}</flux:badge>
            @endif
        </header>

        @if ($sinCasillas->isNotEmpty())
            <flux:callout color="red" icon="exclamation-triangle" :heading="__('Municipios sin casillas (:n)', ['n' => $sinCasillas->count()])">
                <ul class="list-inside list-disc text-sm">
                    @foreach ($sinCasillas as $m)
                        <li>{{ $m->id_municipio }} — {{ $m->nombre }}</li>
                    @endforeach
                </ul>
            </flux:callout>
        @endif

        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('ID municipio') }}</flux:table.column>
                    <flux:table.column>{{ __('Nombre') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Casillas') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Actas esperadas') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($cobertura as $fila)
                        <flux:table.row :key="$fila->id_municipio" @class(['bg-red-50 dark:bg-red-950' => $fila->casillas === 0])>
                            <flux:table.cell>{{ $fila->id_municipio }}</flux:table.cell>
                            <flux:table.cell>{{ $fila->nombre }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $fila->casillas }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $fila->actas_esperadas }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4">
                                <flux:text class="py-4 text-center">
                                    {{ __('Catálogo vacío: importe los municipios con') }} <code>php artisan catalog:import municipios ...</code>
                                </flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <flux:text class="text-xs">
            [ABIERTO-01] {{ __('La regla de cobertura de CHERÁN (ID 24) debe ratificarse con DEOE/COTAPREP antes del Gate 0.') }}
        </flux:text>
    </div>
</x-layouts::app>
