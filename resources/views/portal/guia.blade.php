@extends('portal.layout')

@section('title', 'Guía y descargas')

@section('content')
    <div class="space-y-8">
        <header class="space-y-2">
            <nav aria-label="{{ __('Migas') }}" class="text-sm">
                <flux:link :href="route('portal.inicio')">{{ __('← Inicio') }}</flux:link>
            </nav>
            <flux:heading size="xl" level="1">{{ __('Guía de lectura y descargas') }}</flux:heading>
        </header>

        <section class="space-y-3" aria-labelledby="como-funciona">
            <flux:heading size="lg" level="2" id="como-funciona">{{ __('¿Cómo se forman los resultados?') }}</flux:heading>

            <div class="grid gap-4 md:grid-cols-2">
                <flux:card class="text-sm">
                    <flux:heading size="base" level="3">{{ __('1. Captura redundante') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Cada acta se captura tres veces, de forma ciega (quien captura no ve las capturas anteriores). Si las capturas coinciden, el acta se contabiliza automáticamente; si discrepan, pasa a validación con cotejo contra la imagen.') }}
                    </flux:text>
                </flux:card>

                <flux:card class="text-sm">
                    <flux:heading size="base" level="3">{{ __('2. Regla de oro: CONTABILIZADA=1') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Solo suman las actas') }} <strong>{{ __('contabilizadas') }}</strong>.
                        {{ __('Las actas que exceden la lista nominal o están totalmente ilegibles se capturan y publican, pero no suman. Las actas fuera de catálogo se publican con tratamiento separado.') }}
                    </flux:text>
                </flux:card>

                <flux:card class="text-sm">
                    <flux:heading size="base" level="3">{{ __('3. MR y RP separados') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('En diputaciones, los resultados por distrito son de') }}
                        <strong>{{ __('mayoría relativa (MR)') }}</strong>;
                        {{ __('el resumen general de entidad sí incluye') }}
                        <strong>{{ __('representación proporcional (MR+RP)') }}</strong>.
                        {{ __('Los votos nunca se duplican.') }}
                    </flux:text>
                </flux:card>

                <flux:card class="text-sm">
                    <flux:heading size="base" level="3">{{ __('4. Cortes inmutables con hash') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Los resultados se publican por cortes versionados (≥3 por hora en jornada). Cada acta y cada archivo llevan hash') }}
                        <strong>SHA-256</strong>:
                        {{ __('lo publicado no se modifica; una corrección genera un corte nuevo.') }}
                    </flux:text>
                </flux:card>
            </div>

            <flux:text class="text-sm">
                {{ __('Los porcentajes se') }} <strong>{{ __('truncan') }}</strong>
                {{ __('a cuatro decimales (nunca se redondean), conforme al criterio oficial. La participación ciudadana se calcula sobre la lista nominal de las actas contabilizadas.') }}
            </flux:text>
        </section>

        <section id="descargas" class="space-y-3" aria-labelledby="titulo-descargas">
            <flux:heading size="lg" level="2" id="titulo-descargas">{{ __('Descargas — base de datos Formato 18.5') }}</flux:heading>

            <flux:text class="text-sm">
                {{ __('Cada corte genera un ZIP con nomenclatura oficial, las actas publicadas en CSV (UTF-8), el catálogo de candidaturas y un') }}
                <code>LEEME.txt</code>
                {{ __('con las reglas de agregación. Verifica el hash SHA-256 antes de difundir.') }}
            </flux:text>

            @forelse ($elecciones as $eleccion)
                <flux:card>
                    <flux:heading size="base" level="3">
                        {{ $eleccion->nombre }}
                        <flux:text class="text-sm font-normal">({{ $eleccion->clave }})</flux:text>
                    </flux:heading>

                    @php($archivos = $archivosPorEleccion[$eleccion->clave])

                    @if ($archivos->isEmpty())
                        <flux:text class="mt-2 text-sm">{{ __('Sin archivos publicados todavía.') }}</flux:text>
                    @else
                        <ul class="mt-2 divide-y divide-neutral-100 text-sm dark:divide-zinc-700">
                            @foreach ($archivos as $archivo)
                                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                                    <flux:badge size="sm" variant="subtle">{{ $archivo->tipo }}</flux:badge>
                                    <flux:link :href="'/api/v1/descargas/'.$archivo->id" download class="font-mono text-xs">
                                        {{ $archivo->nombre_oficial }}
                                    </flux:link>
                                    <flux:text class="text-xs">
                                        {{ number_format($archivo->tamano_bytes / 1024, 1) }} KiB · {{ __('corte') }} #{{ $archivo->corte_id }}
                                    </flux:text>
                                    <flux:text class="max-w-full break-all font-mono text-[10px]" :title="__('Hash SHA-256 del archivo')">
                                        sha256:{{ $archivo->hash_sha256 }}
                                    </flux:text>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </flux:card>
            @empty
                <flux:text class="text-sm">{{ __('No hay elecciones activas.') }}</flux:text>
            @endforelse

            <flux:card class="text-sm">
                <flux:heading size="base" level="3">{{ __('¿Cómo verifico un hash?') }}</flux:heading>
                <ol class="mt-2 list-decimal space-y-1 pl-5">
                    <li>{{ __('Descarga el archivo (el enlace expone su hash SHA-256).') }}</li>
                    <li>{{ __('Calcula el hash') }}: <code>sha256sum archivo.zip</code> (Linux) {{ __('o') }} <code>CertUtil -hashfile archivo.zip SHA256</code> (Windows).</li>
                    <li>
                        {{ __('Compara con el hash publicado en el corte y en la') }}
                        <flux:link href="/api/v1/elecciones">{{ __('API pública') }}</flux:link>.
                    </li>
                </ol>
            </flux:card>
        </section>

        <section class="space-y-2" aria-labelledby="titulo-api">
            <flux:heading size="lg" level="2" id="titulo-api">{{ __('API pública') }}</flux:heading>
            <flux:text class="text-sm">
                {{ __('Developers: la API v1') }} (<code>/api/v1</code>)
                {{ __('ofrece cortes, resúmenes, resultados agregados, detalle e imágenes de actas publicadas — solo lectura, con rate limiting y hashes verificables. Empieza en') }}
                <flux:link href="/api/v1/elecciones">/api/v1/elecciones</flux:link>.
            </flux:text>
        </section>
    </div>
@endsection
