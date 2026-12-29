@extends('portal.layout')

@section('title', 'Resultados — '.$eleccion->nombre)

@section('content')
    @php
        $esDiputaciones = $eleccion->clave === \App\Modules\Catalogos\Models\Eleccion::DIPUTACIONES;
        $grupos = $resultados->groupBy(fn ($f) => $f->nivel.'|'.($f->id_distrito ?? 'null').'|'.($f->id_municipio ?? 'null'));
    @endphp

    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="{{ __('Migas') }}" class="text-sm">
                <flux:link :href="route('portal.inicio')">{{ __('← Inicio') }}</flux:link>
            </nav>
            <flux:heading size="xl" level="1">{{ $eleccion->nombre }}</flux:heading>
            <flux:text class="text-sm">
                {{ __('Corte') }} <strong>#{{ $corte->numero_corte }}</strong> · {{ $corte->etiqueta }} ·
                {{ __('publicado') }} {{ $corte->fecha_hora->format('d/m/Y H:i') }} h ·
                <span class="break-all" title="{{ __('Hash SHA-256 del paquete') }}">sha256:{{ $corte->hash_paquete }}</span>
            </flux:text>
        </header>

        @if ($resumen !== null)
            <flux:card>
                <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Actas contabilizadas') }}</dt>
                        <dd class="font-semibold">{{ $resumen->actas_contabilizadas }} / {{ $resumen->actas_registradas }}</dd>
                    </div>
                    <div>
                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Votos C_CS') }}</dt>
                        <dd class="font-semibold">{{ number_format($resumen->total_votos_c_cs, 0, ',', '.') }}</dd>
                    </div>
                    @if ($esDiputaciones)
                        <div>
                            <dt class="text-neutral-500 dark:text-zinc-400">MR · RP</dt>
                            <dd class="font-semibold">{{ number_format($resumen->total_votos_mr, 0, ',', '.') }} · {{ number_format($resumen->total_votos_rp, 0, ',', '.') }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Participación') }}</dt>
                        <dd class="font-semibold">{{ number_format($resumen->porcentaje_participacion, 4) }}%</dd>
                    </div>
                </dl>
            </flux:card>
        @endif

        {{-- Filtros + selector de corte (URL compartible) --}}
        <form method="GET" action="{{ route('portal.resultados', $eleccion->clave) }}">
            <flux:card class="flex flex-wrap items-end gap-3">
                <flux:select name="corte" :label="__('Corte')" class="w-56">
                    @foreach ($cortes as $otro)
                        <option value="{{ $otro->id }}" @selected($otro->id === $corte->id)>
                            #{{ $otro->numero_corte }} · {{ $otro->etiqueta }}
                        </option>
                    @endforeach
                </flux:select>

                <flux:select name="nivel" :label="__('Nivel')" class="w-48">
                    <option value="">{{ __('Todos') }}</option>
                    <option value="entidad" @selected($filtros['nivel'] === 'entidad')>{{ __('Entidad') }}</option>
                    @if ($esDiputaciones)
                        <option value="distrito" @selected($filtros['nivel'] === 'distrito')>{{ __('Distrito (MR)') }}</option>
                    @endif
                    <option value="municipio" @selected($filtros['nivel'] === 'municipio')>{{ __('Municipio') }}</option>
                </flux:select>

                <flux:input type="number" name="distrito" :label="__('Distrito (id)')" :value="$filtros['id_distrito']" class="w-32" />
                <flux:input type="number" name="municipio" :label="__('Municipio (id)')" :value="$filtros['id_municipio']" class="w-32" />

                <flux:button type="submit" variant="primary" icon="funnel">{{ __('Filtrar') }}</flux:button>
                <flux:link :href="route('portal.resultados', $eleccion->clave)" class="py-2">{{ __('Limpiar') }}</flux:link>
            </flux:card>
        </form>

        @if ($grupos->isEmpty())
            <div class="rounded-xl border border-dashed border-neutral-300 p-6 text-center dark:border-zinc-600">
                <flux:text>{{ __('Sin resultados para este filtro en el corte seleccionado.') }}</flux:text>
            </div>
        @endif

        @foreach ($grupos as $claveGrupo => $filas)
            @php($primera = $filas->first())
            <section class="space-y-2" aria-label="{{ __('Resultados :g', ['g' => $claveGrupo]) }}">
                <flux:heading size="lg" level="2">
                    {{ $esDiputaciones && $primera->nivel === 'distrito'
                        ? 'Distrito '.($primera->distrito?->nombre ?? $primera->id_distrito).' — mayoría relativa (MR)'
                        : ($primera->nivel === 'entidad'
                            ? ($esDiputaciones ? 'Resumen general de entidad — MR+RP' : 'Resultado de entidad')
                            : 'Municipio '.($primera->municipio?->nombre ?? $primera->id_municipio)) }}
                </flux:heading>

                <div class="overflow-x-auto">
                    <flux:table>
                        <caption class="sr-only">{{ __('Votos y porcentajes por candidatura, corte :e', ['e' => $corte->etiqueta]) }}</caption>

                        <flux:table.columns>
                            <flux:table.column scope="col">{{ __('Candidatura / concepto') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('Votos') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('Porcentaje') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('Actas contabilizadas') }}</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($filas as $fila)
                                @if ($fila->esControl())
                                    @php($etiquetas = ['no_registradas' => 'No registradas', 'nulos' => 'Nulos', 'total' => 'Total'])
                                    <flux:table.row class="bg-neutral-50 font-medium dark:bg-zinc-900">
                                        <th scope="row" class="[:where(&)]:py-3 [:where(&)]:px-3 first:ps-0 last:pe-0 text-start text-sm font-medium">
                                            {{ $etiquetas[$fila->tipo_control] ?? $fila->tipo_control }}
                                        </th>
                                        <flux:table.cell align="end">{{ number_format($fila->votos, 0, ',', '.') }}</flux:table.cell>
                                        <flux:table.cell align="end">{{ $fila->porcentaje !== null ? number_format($fila->porcentaje, 4) : '—' }}%</flux:table.cell>
                                        <flux:table.cell align="end">{{ $fila->actas_contabilizadas }}</flux:table.cell>
                                    </flux:table.row>
                                @else
                                    <flux:table.row>
                                        <th scope="row" class="[:where(&)]:py-3 [:where(&)]:px-3 first:ps-0 last:pe-0 text-start text-sm font-normal">
                                            {{ $fila->opcion?->nombre ?? 'Opción '.$fila->opcion_id }}
                                            <flux:text class="text-xs">({{ $fila->opcion?->tipo ?? '—' }})</flux:text>
                                        </th>
                                        <flux:table.cell align="end">{{ number_format($fila->votos, 0, ',', '.') }}</flux:table.cell>
                                        <flux:table.cell align="end">{{ number_format($fila->porcentaje, 4) }}%</flux:table.cell>
                                        <flux:table.cell align="end">{{ $fila->actas_contabilizadas }}</flux:table.cell>
                                    </flux:table.row>
                                @endif
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            </section>
        @endforeach

        <flux:text class="text-xs">
            {{ __('Porcentajes truncados a cuatro decimales (criterio oficial, nunca redondeo). Solo suman las actas contabilizadas (CONTABILIZADA=1). Fuente: corte') }}
            #{{ $corte->numero_corte }} ({{ $corte->etiqueta }}),
            {{ __('publicación inmutable — toda corrección es un nuevo corte.') }}
        </flux:text>
    </div>
@endsection
