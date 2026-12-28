@extends('portal.layout')

@section('title', 'Resultados — '.$eleccion->nombre)

@section('content')
    @php
        $esDiputaciones = $eleccion->clave === \App\Modules\Catalogos\Models\Eleccion::DIPUTACIONES;
        $grupos = $resultados->groupBy(fn ($f) => $f->nivel.'|'.($f->id_distrito ?? 'null').'|'.($f->id_municipio ?? 'null'));
    @endphp

    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="Migas" class="text-sm">
                <a href="{{ route('portal.inicio') }}" class="text-blue-700 underline dark:text-blue-300">← Inicio</a>
            </nav>
            <h1 class="text-2xl font-bold">{{ $eleccion->nombre }}</h1>
            <p class="text-sm text-neutral-600 dark:text-zinc-400">
                Corte <strong>#{{ $corte->numero_corte }}</strong> · {{ $corte->etiqueta }} ·
                publicado {{ $corte->fecha_hora->format('d/m/Y H:i') }} h ·
                <span class="break-all" title="Hash SHA-256 del paquete">sha256:{{ $corte->hash_paquete }}</span>
            </p>
        </header>

        @if ($resumen !== null)
            <dl class="grid grid-cols-2 gap-3 rounded-xl border border-neutral-200 bg-white p-4 text-sm sm:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-800">
                <div>
                    <dt class="text-neutral-500 dark:text-zinc-400">Actas contabilizadas</dt>
                    <dd class="font-semibold">{{ $resumen->actas_contabilizadas }} / {{ $resumen->actas_registradas }}</dd>
                </div>
                <div>
                    <dt class="text-neutral-500 dark:text-zinc-400">Votos C_CS</dt>
                    <dd class="font-semibold">{{ number_format($resumen->total_votos_c_cs, 0, ',', '.') }}</dd>
                </div>
                @if ($esDiputaciones)
                    <div>
                        <dt class="text-neutral-500 dark:text-zinc-400">MR · RP</dt>
                        <dd class="font-semibold">{{ number_format($resumen->total_votos_mr, 0, ',', '.') }} · {{ number_format($resumen->total_votos_rp, 0, ',', '.') }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-neutral-500 dark:text-zinc-400">Participación</dt>
                    <dd class="font-semibold">{{ number_format($resumen->porcentaje_participacion, 4) }}%</dd>
                </div>
            </dl>
        @endif

        {{-- Filtros + selector de corte (URL compartible) --}}
        <form method="GET" action="{{ route('portal.resultados', $eleccion->clave) }}"
              class="flex flex-wrap items-end gap-3 rounded-xl border border-neutral-200 bg-white p-4 text-sm dark:border-zinc-700 dark:bg-zinc-800">
            <div>
                <label for="corte" class="mb-1 block text-xs font-medium text-neutral-500">Corte</label>
                <select id="corte" name="corte" class="rounded-lg border border-neutral-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900">
                    @foreach ($cortes as $otro)
                        <option value="{{ $otro->id }}" @selected($otro->id === $corte->id)>
                            #{{ $otro->numero_corte }} · {{ $otro->etiqueta }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="nivel" class="mb-1 block text-xs font-medium text-neutral-500">Nivel</label>
                <select id="nivel" name="nivel" class="rounded-lg border border-neutral-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900">
                    <option value="">Todos</option>
                    <option value="entidad" @selected($filtros['nivel'] === 'entidad')>Entidad</option>
                    @if ($esDiputaciones)
                        <option value="distrito" @selected($filtros['nivel'] === 'distrito')>Distrito (MR)</option>
                    @endif
                    <option value="municipio" @selected($filtros['nivel'] === 'municipio')>Municipio</option>
                </select>
            </div>

            <div>
                <label for="distrito" class="mb-1 block text-xs font-medium text-neutral-500">Distrito (id)</label>
                <input id="distrito" type="number" name="distrito" value="{{ $filtros['id_distrito'] }}"
                       class="w-28 rounded-lg border border-neutral-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900" />
            </div>

            <div>
                <label for="municipio" class="mb-1 block text-xs font-medium text-neutral-500">Municipio (id)</label>
                <input id="municipio" type="number" name="municipio" value="{{ $filtros['id_municipio'] }}"
                       class="w-28 rounded-lg border border-neutral-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900" />
            </div>

            <button class="rounded-lg bg-neutral-900 px-4 py-2 font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                Filtrar
            </button>
            <a href="{{ route('portal.resultados', $eleccion->clave) }}" class="py-2 text-neutral-500 underline">Limpiar</a>
        </form>

        @if ($grupos->isEmpty())
            <p class="rounded-xl border border-dashed border-neutral-300 p-6 text-center text-neutral-500 dark:border-zinc-600">
                Sin resultados para este filtro en el corte seleccionado.
            </p>
        @endif

        @foreach ($grupos as $claveGrupo => $filas)
            @php($primera = $filas->first())
            <section class="space-y-2" aria-label="Resultados {{ $claveGrupo }}">
                <h2 class="text-lg font-semibold">
                    {{ $esDiputaciones && $primera->nivel === 'distrito'
                        ? 'Distrito '.($primera->distrito?->nombre ?? $primera->id_distrito).' — mayoría relativa (MR)'
                        : ($primera->nivel === 'entidad'
                            ? ($esDiputaciones ? 'Resumen general de entidad — MR+RP' : 'Resultado de entidad')
                            : 'Municipio '.($primera->municipio?->nombre ?? $primera->id_municipio)) }}
                </h2>

                <div class="overflow-x-auto rounded-xl border border-neutral-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <table class="w-full text-sm">
                        <caption class="sr-only">Votos y porcentajes por candidatura, corte {{ $corte->etiqueta }}</caption>
                        <thead class="border-b border-neutral-200 text-left text-xs uppercase text-neutral-500 dark:border-zinc-700 dark:text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-2">Candidatura / concepto</th>
                                <th scope="col" class="px-4 py-2 text-right">Votos</th>
                                <th scope="col" class="px-4 py-2 text-right">Porcentaje</th>
                                <th scope="col" class="px-4 py-2 text-right">Actas contabilizadas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($filas as $fila)
                                @if ($fila->esControl())
                                    @php($etiquetas = ['no_registradas' => 'No registradas', 'nulos' => 'Nulos', 'total' => 'Total'])
                                    <tr class="border-t border-neutral-100 bg-neutral-50 font-medium dark:border-zinc-700 dark:bg-zinc-900">
                                        <th scope="row" class="px-4 py-2 text-left">{{ $etiquetas[$fila->tipo_control] ?? $fila->tipo_control }}</th>
                                        <td class="px-4 py-2 text-right">{{ number_format($fila->votos, 0, ',', '.') }}</td>
                                        <td class="px-4 py-2 text-right">{{ $fila->porcentaje !== null ? number_format($fila->porcentaje, 4) : '—' }}%</td>
                                        <td class="px-4 py-2 text-right">{{ $fila->actas_contabilizadas }}</td>
                                    </tr>
                                @else
                                    <tr class="border-t border-neutral-100 dark:border-zinc-700">
                                        <th scope="row" class="px-4 py-2 text-left">
                                            {{ $fila->opcion?->nombre ?? 'Opción '.$fila->opcion_id }}
                                            <span class="text-xs text-neutral-400">({{ $fila->opcion?->tipo ?? '—' }})</span>
                                        </th>
                                        <td class="px-4 py-2 text-right">{{ number_format($fila->votos, 0, ',', '.') }}</td>
                                        <td class="px-4 py-2 text-right">{{ number_format($fila->porcentaje, 4) }}%</td>
                                        <td class="px-4 py-2 text-right">{{ $fila->actas_contabilizadas }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach

        <p class="text-xs text-neutral-500 dark:text-zinc-400">
            Porcentajes truncados a cuatro decimales (criterio oficial, nunca redondeo). Solo suman las
            actas contabilizadas (CONTABILIZADA=1). Fuente: corte #{{ $corte->numero_corte }}
            ({{ $corte->etiqueta }}), publicación inmutable — toda corrección es un nuevo corte.
        </p>
    </div>
@endsection