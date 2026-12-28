@extends('portal.layout')

@section('title', 'Acta '.$snapshot['CLAVE_ACTA'])

@section('content')
    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="Migas" class="text-sm">
                <a href="{{ route('portal.inicio') }}" class="text-blue-700 underline dark:text-blue-300">← Inicio</a>
                <span class="mx-1 text-neutral-400">/</span>
                <a href="{{ route('portal.actas.index', $eleccion->clave) }}" class="text-blue-700 underline dark:text-blue-300">Actas publicadas</a>
            </nav>
            <h1 class="font-mono text-2xl font-bold">{{ $snapshot['CLAVE_ACTA'] }}</h1>
            <p class="text-sm text-neutral-600 dark:text-zinc-400">
                {{ $eleccion->nombre }} · casilla <span class="font-mono">{{ $snapshot['CLAVE_CASILLA'] ?? '—' }}</span>
                · tipo {{ $snapshot['TIPO_ACTA'] }} · estado publicado: <strong>{{ $snapshot['ESTADO_ACTA'] }}</strong>
            </p>
        </header>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="space-y-3" aria-label="Datos del acta">
                <h2 class="text-lg font-semibold">Datos congelados en el corte</h2>

                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 rounded-xl border border-neutral-200 bg-white p-4 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <dt class="text-neutral-500 dark:text-zinc-400">Contabilizada</dt>
                    <dd class="font-medium">{{ (int) $snapshot['CONTABILIZADA'] === 1 ? 'Sí (suma a agregados)' : 'No (no suma)' }}</dd>

                    <dt class="text-neutral-500 dark:text-zinc-400">Total de votos calculado</dt>
                    <dd class="font-medium">{{ number_format($snapshot['TOTAL_VOTOS_CALCULADO'], 0, ',', '.') }}</dd>

                    <dt class="text-neutral-500 dark:text-zinc-400">No registradas</dt>
                    <dd>{{ number_format($snapshot['NO_REGISTRADAS'], 0, ',', '.') }}</dd>

                    <dt class="text-neutral-500 dark:text-zinc-400">Nulos</dt>
                    <dd>{{ number_format($snapshot['NULOS'], 0, ',', '.') }}</dd>

                    <dt class="text-neutral-500 dark:text-zinc-400">Fuera de catálogo</dt>
                    <dd>{{ $snapshot['FUERA_DE_CATALOGO'] ? 'Sí — tratamiento separado' : 'No' }}</dd>

                    @if (! empty($snapshot['MOTIVO_NO_CONTABILIZACION']))
                        <dt class="text-neutral-500 dark:text-zinc-400">Motivo de no contabilización</dt>
                        <dd>{{ $snapshot['MOTIVO_NO_CONTABILIZACION'] }}</dd>
                    @endif

                    @if (! empty($snapshot['OBSERVACIONES']))
                        <dt class="text-neutral-500 dark:text-zinc-400">Observaciones</dt>
                        <dd>{{ $snapshot['OBSERVACIONES'] }}</dd>
                    @endif

                    <dt class="text-neutral-500 dark:text-zinc-400">Publicado en</dt>
                    <dd>{{ \Illuminate\Support\Carbon::parse($snapshot['PUBLICADO_EN'])->format('d/m/Y H:i') }} h</dd>
                </dl>

                <div class="rounded-xl border border-neutral-200 bg-white p-4 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="font-semibold">Votos por opción</h3>
                    @forelse ($snapshot['VOTOS'] as $opcionId => $votos)
                        <p class="mt-1 flex justify-between border-t border-neutral-100 py-1 dark:border-zinc-700">
                            <span>Opción <code>{{ $opcionId }}</code></span>
                            <span class="font-medium">{{ number_format($votos, 0, ',', '.') }}</span>
                        </p>
                    @empty
                        <p class="mt-1 text-neutral-500">Sin votos registrados (acta fuera de catálogo o sin captura).</p>
                    @endforelse
                </div>

                <div class="rounded-xl border border-neutral-200 bg-white p-4 text-xs dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="font-semibold">Integridad (SHA-256)</h3>
                    <p class="mt-1 break-all text-neutral-500 dark:text-zinc-400">
                        Hash del snapshot: <code>{{ $publicada->hash_snapshot }}</code>
                    </p>
                    @if (! empty($snapshot['HASH_IMAGEN']))
                        <p class="mt-1 break-all text-neutral-500 dark:text-zinc-400">
                            Hash de la imagen: <code>{{ $snapshot['HASH_IMAGEN'] }}</code>
                        </p>
                    @endif
                    <p class="mt-2 text-neutral-400 dark:text-zinc-500">
                        Verificable contra el paquete 18.5 (<a href="{{ route('portal.guia') }}#descargas" class="underline">descargas</a>)
                        y la API pública. Publicación inmutable: este dato no se modifica; una corrección
                        exige un nuevo corte.
                    </p>
                </div>
            </section>

            <section class="space-y-3" aria-label="Imagen digitalizada">
                <h2 class="text-lg font-semibold">Acta digitalizada</h2>

                @if ($tieneImagen)
                    <figure class="rounded-xl border border-neutral-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-800">
                        <img src="{{ $urlImagen }}" alt="Acta digitalizada {{ $snapshot['CLAVE_ACTA'] }}"
                             loading="lazy"
                             class="mx-auto max-h-[70vh] rounded" />
                        <figcaption class="mt-2 text-center text-xs text-neutral-500 dark:text-zinc-400">
                            Imagen servida por la API pública con verificación de hash contra el snapshot.
                        </figcaption>
                    </figure>
                @else
                    <p class="rounded-xl border border-dashed border-neutral-300 p-6 text-center text-sm text-neutral-500 dark:border-zinc-600">
                        Esta acta no tiene imagen digitalizada publicada.
                    </p>
                @endif
            </section>
        </div>
    </div>
@endsection