@extends('portal.layout')

@section('title', 'Actas publicadas — '.$eleccion->nombre)

@section('content')
    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="Migas" class="text-sm">
                <a href="{{ route('portal.inicio') }}" class="text-blue-700 underline dark:text-blue-300">← Inicio</a>
                <span class="mx-1 text-neutral-400">/</span>
                <a href="{{ route('portal.resultados', $eleccion->clave) }}" class="text-blue-700 underline dark:text-blue-300">{{ $eleccion->nombre }}</a>
            </nav>
            <h1 class="text-2xl font-bold">Actas publicadas</h1>
            <p class="text-sm text-neutral-600 dark:text-zinc-400">
                Cada acta se muestra tal como se congeló en su corte (snapshot inmutable con hash
                SHA-256). Busca el acta de tu casilla en <strong>Tu Sección</strong>.
            </p>
        </header>

        <form method="GET" action="{{ route('portal.actas.index', $eleccion->clave) }}"
              class="flex flex-wrap items-end gap-3 rounded-xl border border-neutral-200 bg-white p-4 text-sm dark:border-zinc-700 dark:bg-zinc-800">
            <div>
                <label for="casilla" class="mb-1 block text-xs font-medium text-neutral-500">Tu Sección — clave de casilla</label>
                <input id="casilla" type="text" name="casilla" value="{{ $filtros['clave_casilla'] }}"
                       placeholder="p. ej. 160001B0100"
                       class="w-56 rounded-lg border border-neutral-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900" />
            </div>
            <div>
                <label for="acta" class="mb-1 block text-xs font-medium text-neutral-500">Clave de acta</label>
                <input id="acta" type="text" name="acta" value="{{ $filtros['clave_acta'] }}"
                       class="w-56 rounded-lg border border-neutral-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900" />
            </div>
            <button class="rounded-lg bg-neutral-900 px-4 py-2 font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                Buscar
            </button>
            <a href="{{ route('portal.actas.index', $eleccion->clave) }}" class="py-2 text-neutral-500 underline">Limpiar</a>
        </form>

        <div class="overflow-x-auto rounded-xl border border-neutral-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
            <table class="w-full text-sm">
                <caption class="sr-only">Actas publicadas de {{ $eleccion->nombre }}</caption>
                <thead class="border-b border-neutral-200 text-left text-xs uppercase text-neutral-500 dark:border-zinc-700 dark:text-zinc-400">
                    <tr>
                        <th scope="col" class="px-4 py-2">Clave de acta</th>
                        <th scope="col" class="px-4 py-2">Casilla</th>
                        <th scope="col" class="px-4 py-2">Tipo</th>
                        <th scope="col" class="px-4 py-2">Estado publicado</th>
                        <th scope="col" class="px-4 py-2">¿Contabilizada?</th>
                        <th scope="col" class="px-4 py-2"><span class="sr-only">Detalle</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($actas as $publicada)
                        @php($d = $publicada->datos_snapshot)
                        <tr class="border-t border-neutral-100 dark:border-zinc-700">
                            <td class="px-4 py-2 font-mono text-xs">{{ $d['CLAVE_ACTA'] }}</td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $d['CLAVE_CASILLA'] ?? '—' }}</td>
                            <td class="px-4 py-2">{{ $d['TIPO_ACTA'] }}</td>
                            <td class="px-4 py-2">{{ $d['ESTADO_ACTA'] }}</td>
                            <td class="px-4 py-2">
                                @if ((int) $d['CONTABILIZADA'] === 1)
                                    <span class="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900 dark:text-green-200">Sí — suma</span>
                                @else
                                    <span class="rounded bg-neutral-100 px-2 py-0.5 text-xs font-medium text-neutral-600 dark:bg-zinc-700 dark:text-zinc-300">No — no suma</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right">
                                <a href="{{ route('portal.actas.show', [$eleccion->clave, $d['CLAVE_ACTA']]) }}"
                                   class="text-blue-700 underline dark:text-blue-300">Ver acta</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-neutral-500">
                                Sin actas publicadas con esos criterios.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <p class="text-xs text-neutral-500 dark:text-zinc-400">
            Se muestran hasta 500 actas por consulta. Las actas fuera de catálogo se publican con
            tratamiento separado y no suman a los agregados (CP-08).
        </p>
    </div>
@endsection