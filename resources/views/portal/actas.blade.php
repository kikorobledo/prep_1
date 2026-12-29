@extends('portal.layout')

@section('title', 'Actas publicadas — '.$eleccion->nombre)

@section('content')
    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="{{ __('Migas') }}" class="text-sm">
                <flux:link :href="route('portal.inicio')">{{ __('← Inicio') }}</flux:link>
                <span class="mx-1 text-neutral-400">/</span>
                <flux:link :href="route('portal.resultados', $eleccion->clave)">{{ $eleccion->nombre }}</flux:link>
            </nav>
            <flux:heading size="xl" level="1">{{ __('Actas publicadas') }}</flux:heading>
            <flux:text class="text-sm">
                {{ __('Cada acta se muestra tal como se congeló en su corte (snapshot inmutable con hash SHA-256). Busca el acta de tu casilla en') }}
                <strong>{{ __('Tu Sección') }}</strong>.
            </flux:text>
        </header>

        <form method="GET" action="{{ route('portal.actas.index', $eleccion->clave) }}">
            <flux:card class="flex flex-wrap items-end gap-3">
                <flux:input
                    type="text"
                    name="casilla"
                    :label="__('Tu Sección — clave de casilla')"
                    :value="$filtros['clave_casilla']"
                    :placeholder="__('p. ej. 160001B0100')"
                    class="w-56"
                />
                <flux:input type="text" name="acta" :label="__('Clave de acta')" :value="$filtros['clave_acta']" class="w-56" />

                <flux:button type="submit" variant="primary" icon="magnifying-glass">{{ __('Buscar') }}</flux:button>
                <flux:link :href="route('portal.actas.index', $eleccion->clave)" class="py-2">{{ __('Limpiar') }}</flux:link>
            </flux:card>
        </form>

        <div class="overflow-x-auto">
            <flux:table>
                <caption class="sr-only">{{ __('Actas publicadas de :e', ['e' => $eleccion->nombre]) }}</caption>

                <flux:table.columns>
                    <flux:table.column scope="col">{{ __('Clave de acta') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Casilla') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Tipo') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Estado publicado') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('¿Contabilizada?') }}</flux:table.column>
                    <flux:table.column scope="col" align="end"><span class="sr-only">{{ __('Detalle') }}</span></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($actas as $publicada)
                        @php($d = $publicada->datos_snapshot)
                        <flux:table.row>
                            <flux:table.cell class="font-mono text-xs">{{ $d['CLAVE_ACTA'] }}</flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $d['CLAVE_CASILLA'] ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $d['TIPO_ACTA'] }}</flux:table.cell>
                            <flux:table.cell>{{ $d['ESTADO_ACTA'] }}</flux:table.cell>
                            <flux:table.cell>
                                @if ((int) $d['CONTABILIZADA'] === 1)
                                    <flux:badge color="green" size="sm">{{ __('Sí — suma') }}</flux:badge>
                                @else
                                    <flux:badge size="sm">{{ __('No — no suma') }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:link :href="route('portal.actas.show', [$eleccion->clave, $d['CLAVE_ACTA']])">
                                    {{ __('Ver acta') }}
                                </flux:link>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6">
                                <flux:text class="py-6 text-center">{{ __('Sin actas publicadas con esos criterios.') }}</flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <flux:text class="text-xs">
            {{ __('Se muestran hasta 500 actas por consulta. Las actas fuera de catálogo se publican con tratamiento separado y no suman a los agregados (CP-08).') }}
        </flux:text>
    </div>
@endsection
