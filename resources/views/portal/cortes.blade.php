@extends('portal.layout')

@section('title', 'Cortes — '.$eleccion->nombre)

@section('content')
    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="{{ __('Migas') }}" class="text-sm">
                <flux:link :href="route('portal.inicio')">{{ __('← Inicio') }}</flux:link>
                <span class="mx-1 text-neutral-400">/</span>
                <flux:link :href="route('portal.resultados', $eleccion->clave)">{{ $eleccion->nombre }}</flux:link>
            </nav>
            <flux:heading size="xl" level="1">{{ __('Cortes de publicación') }}</flux:heading>
            <flux:text class="text-sm">
                {{ __('En jornada electoral se publican al menos') }} <strong>{{ __('3 cortes por hora') }}</strong>.
                {{ __('Cada corte es inmutable: los datos de un corte nunca cambian; una corrección genera un corte nuevo.') }}
            </flux:text>
        </header>

        <div class="overflow-x-auto">
            <flux:table>
                <caption class="sr-only">{{ __('Historial de cortes de :e', ['e' => $eleccion->nombre]) }}</caption>

                <flux:table.columns>
                    <flux:table.column scope="col">{{ __('Corte') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Etiqueta') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Fecha y hora') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Actas') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Archivos') }}</flux:table.column>
                    <flux:table.column scope="col">{{ __('Hash del paquete (SHA-256)') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($cortes as $entrada)
                        @php($corte = $entrada['corte'])
                        <flux:table.row>
                            <flux:table.cell class="font-semibold">#{{ $corte->numero_corte }}</flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $corte->etiqueta }}</flux:table.cell>
                            <flux:table.cell>{{ $corte->fecha_hora->format('d/m/Y H:i:s') }} h</flux:table.cell>
                            <flux:table.cell>{{ $entrada['actas'] }}</flux:table.cell>
                            <flux:table.cell>{{ $entrada['archivos'] }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs break-all font-mono text-xs" :title="$corte->hash_paquete">
                                {{ $corte->hash_paquete }}
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6">
                                <flux:text class="py-6 text-center">{{ __('Aún no hay cortes publicados.') }}</flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <flux:text class="text-xs">
            {{ __('El hash del paquete permite verificar que el ZIP descargado es exactamente el que se publicó en este corte (RD-070). Consulta la') }}
            <flux:link :href="route('portal.guia')">{{ __('guía') }}</flux:link>
            {{ __('para verificarlo tú mismo.') }}
        </flux:text>
    </div>
@endsection
