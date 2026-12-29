@extends('portal.layout')

@section('title', 'Inicio')

@section('content')
    <div class="space-y-8">
        <header class="space-y-2">
            <flux:heading size="2xl" level="1">{{ __('Resultados preliminares — Michoacán 2026–2027') }}</flux:heading>
            <flux:text class="max-w-3xl">
                {{ __('El PREP publica los resultados de la captura de actas por') }} <strong>{{ __('cortes versionados e inmutables') }}</strong>:
                {{ __('cada acta se congela con hash SHA-256 y solo suman las actas contabilizadas. Consulta los resultados por elección, el acta de tu casilla y descarga la base de datos Formato 18.5.') }}
            </flux:text>
        </header>

        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            @forelse ($portada as $entrada)
                @php($eleccion = $entrada['eleccion'])
                @php($corte = $entrada['corte'])
                @php($resumen = $entrada['resumen'])

                <flux:card class="flex flex-col gap-3">
                    <header>
                        <flux:heading size="lg" level="2">{{ $eleccion->nombre }}</flux:heading>
                        <flux:text class="text-sm">
                            {{ $eleccion->cargo }} · {{ __('clave') }} <code>{{ $eleccion->clave }}</code>
                            @if ($eleccion->fecha_jornada)
                                · {{ __('jornada') }} {{ $eleccion->fecha_jornada->format('d/m/Y') }}
                            @endif
                        </flux:text>
                    </header>

                    @if ($corte !== null && $resumen !== null)
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                            <div class="text-neutral-500 dark:text-zinc-400">{{ __('Último corte') }}</div>
                            <div class="font-medium">#{{ $corte->numero_corte }} · {{ $corte->etiqueta }}</div>

                            <div class="text-neutral-500 dark:text-zinc-400">{{ __('Publicado') }}</div>
                            <div>{{ $corte->fecha_hora->format('d/m/Y H:i') }} h</div>

                            <div class="text-neutral-500 dark:text-zinc-400">{{ __('Actas contabilizadas') }}</div>
                            <div class="font-medium">{{ $resumen->actas_contabilizadas }} / {{ $resumen->actas_registradas }}</div>

                            <div class="text-neutral-500 dark:text-zinc-400">{{ __('Participación') }}</div>
                            <div class="font-medium">{{ number_format($resumen->porcentaje_participacion, 4) }}%</div>
                        </dl>

                        <flux:text class="break-all text-xs" title="{{ __('Hash SHA-256 del paquete') }}">
                            sha256:{{ $corte->hash_paquete }}
                        </flux:text>

                        <nav aria-label="{{ __('Enlaces de :c', ['c' => $eleccion->clave]) }}" class="mt-auto flex flex-wrap gap-2 pt-1">
                            <flux:button size="sm" variant="primary" :href="route('portal.resultados', $eleccion->clave)">
                                {{ __('Resultados') }}
                            </flux:button>
                            <flux:button size="sm" variant="outline" :href="route('portal.actas.index', $eleccion->clave)">
                                {{ __('Actas') }}
                            </flux:button>
                            <flux:button size="sm" variant="outline" :href="route('portal.cortes', $eleccion->clave)">
                                {{ __('Cortes') }}
                            </flux:button>
                        </nav>
                    @else
                        <flux:text class="text-sm">
                            {{ __('Sin cortes publicados todavía. El primer corte se generará al iniciar la jornada.') }}
                        </flux:text>
                    @endif
                </flux:card>
            @empty
                <flux:text>{{ __('No hay elecciones activas.') }}</flux:text>
            @endforelse
        </div>

        <flux:card class="text-sm">
            <flux:heading size="lg" level="2">{{ __('¿Cómo leer estos resultados?') }}</flux:heading>
            <flux:text class="mt-1">
                {{ __('Solo suman las actas') }} <strong>{{ __('contabilizadas') }}</strong>;
                {{ __('las actas no contabilizadas y las fuera de catálogo se publican con tratamiento separado pero no suman. En diputaciones, los resultados de distrito son de mayoría relativa (MR) y el resumen general de entidad sí incluye representación proporcional (MR+RP). Los porcentajes se') }}
                <strong>{{ __('truncan') }}</strong>
                {{ __('a cuatro decimales (nunca se redondean).') }}
                <flux:link :href="route('portal.guia')">{{ __('Lee la guía completa') }}</flux:link>.
            </flux:text>
        </flux:card>
    </div>
@endsection
