@extends('portal.layout')

@section('title', 'Acta '.$snapshot['CLAVE_ACTA'])

@section('content')
    <div class="space-y-6">
        <header class="space-y-1">
            <nav aria-label="{{ __('Migas') }}" class="text-sm">
                <flux:link :href="route('portal.inicio')">{{ __('← Inicio') }}</flux:link>
                <span class="mx-1 text-neutral-400">/</span>
                <flux:link :href="route('portal.actas.index', $eleccion->clave)">{{ __('Actas publicadas') }}</flux:link>
            </nav>
            <flux:heading size="xl" level="1" class="font-mono">{{ $snapshot['CLAVE_ACTA'] }}</flux:heading>
            <flux:text class="text-sm">
                {{ $eleccion->nombre }} · {{ __('casilla') }} <span class="font-mono">{{ $snapshot['CLAVE_CASILLA'] ?? '—' }}</span>
                · {{ __('tipo') }} {{ $snapshot['TIPO_ACTA'] }} · {{ __('estado publicado') }}: <strong>{{ $snapshot['ESTADO_ACTA'] }}</strong>
            </flux:text>
        </header>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="space-y-3" aria-label="{{ __('Datos del acta') }}">
                <flux:heading size="lg" level="2">{{ __('Datos congelados en el corte') }}</flux:heading>

                <flux:card>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Contabilizada') }}</dt>
                        <dd class="font-medium">{{ (int) $snapshot['CONTABILIZADA'] === 1 ? __('Sí (suma a agregados)') : __('No (no suma)') }}</dd>

                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Total de votos calculado') }}</dt>
                        <dd class="font-medium">{{ number_format($snapshot['TOTAL_VOTOS_CALCULADO'], 0, ',', '.') }}</dd>

                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('No registradas') }}</dt>
                        <dd>{{ number_format($snapshot['NO_REGISTRADAS'], 0, ',', '.') }}</dd>

                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Nulos') }}</dt>
                        <dd>{{ number_format($snapshot['NULOS'], 0, ',', '.') }}</dd>

                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Fuera de catálogo') }}</dt>
                        <dd>{{ $snapshot['FUERA_DE_CATALOGO'] ? __('Sí — tratamiento separado') : __('No') }}</dd>

                        @if (! empty($snapshot['MOTIVO_NO_CONTABILIZACION']))
                            <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Motivo de no contabilización') }}</dt>
                            <dd>{{ $snapshot['MOTIVO_NO_CONTABILIZACION'] }}</dd>
                        @endif

                        @if (! empty($snapshot['OBSERVACIONES']))
                            <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Observaciones') }}</dt>
                            <dd>{{ $snapshot['OBSERVACIONES'] }}</dd>
                        @endif

                        <dt class="text-neutral-500 dark:text-zinc-400">{{ __('Publicado en') }}</dt>
                        <dd>{{ \Illuminate\Support\Carbon::parse($snapshot['PUBLICADO_EN'])->format('d/m/Y H:i') }} h</dd>
                    </dl>
                </flux:card>

                <flux:card>
                    <flux:heading size="base" level="3">{{ __('Votos por opción') }}</flux:heading>
                    @forelse ($snapshot['VOTOS'] as $opcionId => $votos)
                        <p class="mt-1 flex justify-between border-t border-neutral-100 py-1 text-sm dark:border-zinc-700">
                            <span>{{ __('Opción') }} <code>{{ $opcionId }}</code></span>
                            <span class="font-medium">{{ number_format($votos, 0, ',', '.') }}</span>
                        </p>
                    @empty
                        <flux:text class="mt-1 text-sm">{{ __('Sin votos registrados (acta fuera de catálogo o sin captura).') }}</flux:text>
                    @endforelse
                </flux:card>

                <flux:card>
                    <flux:heading size="base" level="3">{{ __('Integridad (SHA-256)') }}</flux:heading>
                    <flux:text class="mt-1 break-all text-xs">
                        {{ __('Hash del snapshot') }}: <code>{{ $publicada->hash_snapshot }}</code>
                    </flux:text>
                    @if (! empty($snapshot['HASH_IMAGEN']))
                        <flux:text class="mt-1 break-all text-xs">
                            {{ __('Hash de la imagen') }}: <code>{{ $snapshot['HASH_IMAGEN'] }}</code>
                        </flux:text>
                    @endif
                    <flux:text class="mt-2 text-xs">
                        {{ __('Verificable contra el paquete 18.5') }}
                        (<flux:link :href="route('portal.guia').'#descargas'">{{ __('descargas') }}</flux:link>)
                        {{ __('y la API pública. Publicación inmutable: este dato no se modifica; una corrección exige un nuevo corte.') }}
                    </flux:text>
                </flux:card>
            </section>

            <section class="space-y-3" aria-label="{{ __('Imagen digitalizada') }}">
                <flux:heading size="lg" level="2">{{ __('Acta digitalizada') }}</flux:heading>

                @if ($tieneImagen)
                    <figure class="rounded-xl border border-neutral-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-800">
                        <img src="{{ $urlImagen }}" alt="{{ __('Acta digitalizada :c', ['c' => $snapshot['CLAVE_ACTA']]) }}"
                             loading="lazy"
                             class="mx-auto max-h-[70vh] rounded" />
                        <figcaption class="mt-2 text-center text-xs text-neutral-500 dark:text-zinc-400">
                            {{ __('Imagen servida por la API pública con verificación de hash contra el snapshot.') }}
                        </figcaption>
                    </figure>
                @else
                    <div class="rounded-xl border border-dashed border-neutral-300 p-6 text-center dark:border-zinc-600">
                        <flux:text class="text-sm">{{ __('Esta acta no tiene imagen digitalizada publicada.') }}</flux:text>
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection
