@extends('portal.layout')

@section('title', 'Inicio')

@section('content')
    <div class="space-y-8">
        <header class="space-y-2">
            <h1 class="text-3xl font-bold">Resultados preliminares — Michoacán 2026–2027</h1>
            <p class="max-w-3xl text-neutral-600 dark:text-zinc-400">
                El PREP publica los resultados de la captura de actas por <strong>cortes versionados e
                inmutables</strong>: cada acta se congela con hash SHA-256 y solo suman las actas
                contabilizadas. Consulta los resultados por elección, el acta de tu casilla y descarga
                la base de datos Formato 18.5.
            </p>
        </header>

        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            @forelse ($portada as $entrada)
                @php($eleccion = $entrada['eleccion'])
                @php($corte = $entrada['corte'])
                @php($resumen = $entrada['resumen'])

                <article class="flex flex-col gap-3 rounded-xl border border-neutral-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
                    <header>
                        <h2 class="text-lg font-semibold">{{ $eleccion->nombre }}</h2>
                        <p class="text-sm text-neutral-500 dark:text-zinc-400">
                            {{ $eleccion->cargo }} · clave <code>{{ $eleccion->clave }}</code>
                            @if ($eleccion->fecha_jornada)
                                · jornada {{ $eleccion->fecha_jornada->format('d/m/Y') }}
                            @endif
                        </p>
                    </header>

                    @if ($corte !== null && $resumen !== null)
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                            <div class="text-neutral-500 dark:text-zinc-400">Último corte</div>
                            <div class="font-medium">#{{ $corte->numero_corte }} · {{ $corte->etiqueta }}</div>

                            <div class="text-neutral-500 dark:text-zinc-400">Publicado</div>
                            <div>{{ $corte->fecha_hora->format('d/m/Y H:i') }} h</div>

                            <div class="text-neutral-500 dark:text-zinc-400">Actas contabilizadas</div>
                            <div class="font-medium">{{ $resumen->actas_contabilizadas }} / {{ $resumen->actas_registradas }}</div>

                            <div class="text-neutral-500 dark:text-zinc-400">Participación</div>
                            <div class="font-medium">{{ number_format($resumen->porcentaje_participacion, 4) }}%</div>
                        </dl>

                        <p class="break-all text-xs text-neutral-400 dark:text-zinc-500" title="Hash SHA-256 del paquete">
                            sha256:{{ $corte->hash_paquete }}
                        </p>

                        <nav aria-label="Enlaces de {{ $eleccion->clave }}" class="mt-auto flex flex-wrap gap-2 pt-1 text-sm">
                            <a href="{{ route('portal.resultados', $eleccion->clave) }}"
                               class="rounded-lg bg-blue-700 px-3 py-1.5 font-medium text-white hover:bg-blue-600">Resultados</a>
                            <a href="{{ route('portal.actas.index', $eleccion->clave) }}"
                               class="rounded-lg border border-neutral-300 px-3 py-1.5 hover:bg-neutral-100 dark:border-zinc-600 dark:hover:bg-zinc-700">Actas</a>
                            <a href="{{ route('portal.cortes', $eleccion->clave) }}"
                               class="rounded-lg border border-neutral-300 px-3 py-1.5 hover:bg-neutral-100 dark:border-zinc-600 dark:hover:bg-zinc-700">Cortes</a>
                        </nav>
                    @else
                        <p class="text-sm text-neutral-500 dark:text-zinc-400">
                            Sin cortes publicados todavía. El primer corte se generará al iniciar la jornada.
                        </p>
                    @endif
                </article>
            @empty
                <p class="text-neutral-500">No hay elecciones activas.</p>
            @endforelse
        </div>

        <section class="rounded-xl border border-neutral-200 bg-white p-5 text-sm dark:border-zinc-700 dark:bg-zinc-800">
            <h2 class="font-semibold">¿Cómo leer estos resultados?</h2>
            <p class="mt-1 text-neutral-600 dark:text-zinc-400">
                Solo suman las actas <strong>contabilizadas</strong>; las actas no contabilizadas y las
                fuera de catálogo se publican con tratamiento separado pero no suman. En diputaciones,
                los resultados de distrito son de mayoría relativa (MR) y el resumen general de entidad
                sí incluye representación proporcional (MR+RP). Los porcentajes se <strong>truncan</strong>
                a cuatro decimales (nunca se redondean).
                <a href="{{ route('portal.guia') }}" class="underline">Lee la guía completa</a>.
            </p>
        </section>
    </div>
@endsection