@extends('portal.layout')

@section('title', 'Cortes — '.$eleccion->nombre)

@section('content')
    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="Migas" class="text-sm">
                <a href="{{ route('portal.inicio') }}" class="text-blue-700 underline dark:text-blue-300">← Inicio</a>
                <span class="mx-1 text-neutral-400">/</span>
                <a href="{{ route('portal.resultados', $eleccion->clave) }}" class="text-blue-700 underline dark:text-blue-300">{{ $eleccion->nombre }}</a>
            </nav>
            <h1 class="text-2xl font-bold">Cortes de publicación</h1>
            <p class="text-sm text-neutral-600 dark:text-zinc-400">
                En jornada electoral se publican al menos <strong>3 cortes por hora</strong>. Cada corte
                es inmutable: los datos de un corte nunca cambian; una corrección genera un corte nuevo.
            </p>
        </header>

        <div class="overflow-x-auto rounded-xl border border-neutral-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
            <table class="w-full text-sm">
                <caption class="sr-only">Historial de cortes de {{ $eleccion->nombre }}</caption>
                <thead class="border-b border-neutral-200 text-left text-xs uppercase text-neutral-500 dark:border-zinc-700 dark:text-zinc-400">
                    <tr>
                        <th scope="col" class="px-4 py-2">Corte</th>
                        <th scope="col" class="px-4 py-2">Etiqueta</th>
                        <th scope="col" class="px-4 py-2">Fecha y hora</th>
                        <th scope="col" class="px-4 py-2">Actas</th>
                        <th scope="col" class="px-4 py-2">Archivos</th>
                        <th scope="col" class="px-4 py-2">Hash del paquete (SHA-256)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cortes as $entrada)
                        @php($corte = $entrada['corte'])
                        <tr class="border-t border-neutral-100 dark:border-zinc-700">
                            <td class="px-4 py-2 font-semibold">#{{ $corte->numero_corte }}</td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $corte->etiqueta }}</td>
                            <td class="px-4 py-2">{{ $corte->fecha_hora->format('d/m/Y H:i:s') }} h</td>
                            <td class="px-4 py-2">{{ $entrada['actas'] }}</td>
                            <td class="px-4 py-2">{{ $entrada['archivos'] }}</td>
                            <td class="max-w-xs break-all px-4 py-2 font-mono text-xs text-neutral-500 dark:text-zinc-400"
                                title="{{ $corte->hash_paquete }}">
                                {{ $corte->hash_paquete }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-neutral-500">
                                Aún no hay cortes publicados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <p class="text-xs text-neutral-500 dark:text-zinc-400">
            El hash del paquete permite verificar que el ZIP descargado es exactamente el que se
            publicó en este corte (RD-070). Consulta la <a href="{{ route('portal.guia') }}" class="underline">guía</a>
            para verificarlo tú mismo.
        </p>
    </div>
@endsection