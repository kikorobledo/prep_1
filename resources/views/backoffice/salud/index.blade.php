<x-layouts::app title="Salud del sistema — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.dashboard')" icon="arrow-left" wire:navigate>
                {{ __('Backoffice') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1">{{ __('Salud del sistema') }}</flux:heading>
            <flux:subheading>
                {{ __('Dashboard de jornada: diagnóstico agregado de BD, migraciones, inmutabilidad en base de datos, almacenamiento, caché, tokens y muestra de integridad SHA-256. Misma fuente que') }}
                <code>sistema:salud</code>. {{ __('Generado') }}: {{ $diagnostico['generado'] }}
            </flux:subheading>
        </header>

        @include('backoffice.partials.flash')

        @if (config('prep.simulado'))
            <flux:callout color="amber" icon="beaker" heading="{{ __('[SIMULADO] Ambiente de desarrollo/QA') }}">
                {{ __('Datos sintéticos marcados de forma visible (RD-059/RD-063).') }}
            </flux:callout>
        @endif

        @php
            $colorEstado = match ($diagnostico['estado']) {
                'ok' => 'green',
                'degradado' => 'amber',
                default => 'red',
            };
        @endphp

        <div class="flex flex-wrap items-center gap-3">
            <flux:badge :color="$colorEstado" icon="{{ $diagnostico['estado'] === 'ok' ? 'check-circle' : 'exclamation-triangle' }}">
                {{ __('Estado global') }}: {{ strtoupper($diagnostico['estado']) }}
            </flux:badge>
            <flux:text class="text-xs">
                {{ __('Códigos de referencia (CLI)') }}: 0 ok · 1 {{ __('degradado') }} · 2 {{ __('crítico') }}
            </flux:text>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($diagnostico['checks'] as $check)
                @php
                    $colorCheck = match ($check['estado']) {
                        'ok' => 'green',
                        'degradado' => 'amber',
                        default => 'red',
                    };
                @endphp

                <flux:card>
                    <div class="flex items-center justify-between gap-3">
                        <flux:heading size="base" class="font-medium">{{ $check['nombre'] }}</flux:heading>
                        <flux:badge :color="$colorCheck" size="sm">{{ strtoupper($check['estado']) }}</flux:badge>
                    </div>
                    <flux:text class="mt-2 text-sm">{{ $check['detalle'] }}</flux:text>
                </flux:card>
            @endforeach
        </div>

        @if (is_array($diagnostico['corte']) && $diagnostico['corte'] !== [])
            <section class="space-y-2">
                <flux:heading size="lg">{{ __('Último corte por elección') }}</flux:heading>

                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('Elección') }}</flux:table.column>
                            <flux:table.column>{{ __('Corte') }}</flux:table.column>
                            <flux:table.column>{{ __('Etiqueta') }}</flux:table.column>
                            <flux:table.column>{{ __('Estado') }}</flux:table.column>
                            <flux:table.column>{{ __('Generado') }}</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($diagnostico['corte'] as $clave => $datos)
                                <flux:table.row>
                                    <flux:table.cell class="font-medium">{{ $clave }}</flux:table.cell>
                                    <flux:table.cell>#{{ $datos['id'] }} (n.º {{ $datos['numero_corte'] }})</flux:table.cell>
                                    <flux:table.cell>{{ $datos['etiqueta'] }}</flux:table.cell>
                                    <flux:table.cell>{{ $datos['estado'] }}</flux:table.cell>
                                    <flux:table.cell>{{ $datos['fecha_hora'] }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            </section>
        @endif

        <flux:text class="text-xs">
            {{ __('Respuesta a alertas y procedimientos') }}: <code>docs/RUNBOOK.md</code>.
            {{ __('Verificación profunda de hashes') }}: <code>php artisan prep:verificar-hashes --muestra=200</code>.
        </flux:text>
    </div>
</x-layouts::app>
