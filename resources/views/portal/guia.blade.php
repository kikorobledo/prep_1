@extends('portal.layout')

@section('title', 'Guía y descargas')

@section('content')
    <div class="space-y-8">
        <header class="space-y-2">
            <nav aria-label="Migas" class="text-sm">
                <a href="{{ route('portal.inicio') }}" class="text-blue-700 underline dark:text-blue-300">← Inicio</a>
            </nav>
            <h1 class="text-2xl font-bold">Guía de lectura y descargas</h1>
        </header>

        <section class="space-y-3" aria-labelledby="como-funciona">
            <h2 id="como-funciona" class="text-lg font-semibold">¿Cómo se forman los resultados?</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-neutral-200 bg-white p-5 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="font-semibold">1. Captura redundante</h3>
                    <p class="mt-1 text-neutral-600 dark:text-zinc-400">
                        Cada acta se captura tres veces, de forma ciega (quien captura no ve las
                        capturas anteriores). Si las capturas coinciden, el acta se contabiliza
                        automáticamente; si discrepan, pasa a validación con cotejo contra la imagen.
                    </p>
                </article>
                <article class="rounded-xl border border-neutral-200 bg-white p-5 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="font-semibold">2. Regla de oro: CONTABILIZADA=1</h3>
                    <p class="mt-1 text-neutral-600 dark:text-zinc-400">
                        Solo suman las actas <strong>contabilizadas</strong>. Las actas que exceden la
                        lista nominal o están totalmente ilegibles se capturan y publican, pero no suman.
                        Las actas fuera de catálogo se publican con tratamiento separado.
                    </p>
                </article>
                <article class="rounded-xl border border-neutral-200 bg-white p-5 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="font-semibold">3. MR y RP separados</h3>
                    <p class="mt-1 text-neutral-600 dark:text-zinc-400">
                        En diputaciones, los resultados por distrito son de <strong>mayoría relativa
                        (MR)</strong>; el resumen general de entidad sí incluye
                        <strong>representación proporcional (MR+RP)</strong>. Los votos nunca se duplican.
                    </p>
                </article>
                <article class="rounded-xl border border-neutral-200 bg-white p-5 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="font-semibold">4. Cortes inmutables con hash</h3>
                    <p class="mt-1 text-neutral-600 dark:text-zinc-400">
                        Los resultados se publican por cortes versionados (≥3 por hora en jornada).
                        Cada acta y cada archivo llevan hash <strong>SHA-256</strong>: lo publicado no
                        se modifica; una corrección genera un corte nuevo.
                    </p>
                </article>
            </div>
            <p class="text-sm text-neutral-600 dark:text-zinc-400">
                Los porcentajes se <strong>truncan</strong> a cuatro decimales (nunca se redondean),
                conforme al criterio oficial. La participación ciudadana se calcula sobre la lista
                nominal de las actas contabilizadas.
            </p>
        </section>

        <section id="descargas" class="space-y-3" aria-labelledby="titulo-descargas">
            <h2 id="titulo-descargas" class="text-lg font-semibold">Descargas — base de datos Formato 18.5</h2>
            <p class="text-sm text-neutral-600 dark:text-zinc-400">
                Cada corte genera un ZIP con nomenclatura oficial, las actas publicadas en CSV
                (UTF-8), el catálogo de candidaturas y un <code>LEEME.txt</code> con las reglas de
                agregación. Verifica el hash SHA-256 antes de difundir.
            </p>

            @forelse ($elecciones as $eleccion)
                <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="font-semibold">{{ $eleccion->nombre }} <code class="text-sm font-normal text-neutral-400">({{ $eleccion->clave }})</code></h3>

                    @php($archivos = $archivosPorEleccion[$eleccion->clave])

                    @if ($archivos->isEmpty())
                        <p class="mt-2 text-sm text-neutral-500">Sin archivos publicados todavía.</p>
                    @else
                        <ul class="mt-2 divide-y divide-neutral-100 text-sm dark:divide-zinc-700">
                            @foreach ($archivos as $archivo)
                                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                                    <span class="rounded bg-neutral-100 px-2 py-0.5 text-xs font-medium dark:bg-zinc-700">{{ $archivo->tipo }}</span>
                                    <a href="/api/v1/descargas/{{ $archivo->id }}"
                                       class="font-mono text-xs text-blue-700 underline dark:text-blue-300"
                                       download>
                                        {{ $archivo->nombre_oficial }}
                                    </a>
                                    <span class="text-xs text-neutral-500 dark:text-zinc-400">
                                        {{ number_format($archivo->tamano_bytes / 1024, 1) }} KiB · corte #{{ $archivo->corte_id }}
                                    </span>
                                    <span class="max-w-full break-all font-mono text-[10px] text-neutral-400 dark:text-zinc-500"
                                          title="Hash SHA-256 del archivo">
                                        sha256:{{ $archivo->hash_sha256 }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @empty
                <p class="text-sm text-neutral-500">No hay elecciones activas.</p>
            @endforelse

            <div class="rounded-xl border border-neutral-200 bg-white p-5 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                <h3 class="font-semibold">¿Cómo verifico un hash?</h3>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-neutral-600 dark:text-zinc-400">
                    <li>Descarga el archivo (el enlace expone su hash SHA-256).</li>
                    <li>Calcula el hash: <code>sha256sum archivo.zip</code> (Linux) o <code>CertUtil -hashfile archivo.zip SHA256</code> (Windows).</li>
                    <li>Compara con el hash publicado en el corte y en la <a href="/api/v1/elecciones" class="underline">API pública</a>.</li>
                </ol>
            </div>
        </section>

        <section class="space-y-2" aria-labelledby="titulo-api">
            <h2 id="titulo-api" class="text-lg font-semibold">API pública</h2>
            <p class="text-sm text-neutral-600 dark:text-zinc-400">
                Developers: la API v1 (<code>/api/v1</code>) ofrece cortes, resúmenes, resultados
                agregados, detalle e imágenes de actas publicadas — solo lectura, con rate limiting
                y hashes verificables. Empieza en <a href="/api/v1/elecciones" class="underline">/api/v1/elecciones</a>.
            </p>
        </section>
    </div>
@endsection