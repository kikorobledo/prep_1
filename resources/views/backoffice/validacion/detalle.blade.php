<x-layouts::app :title="'Validación '.$acta->clave_acta.' — Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.validacion.cola')" icon="arrow-left" wire:navigate>
                {{ __('Validación') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1 font-mono">{{ $acta->clave_acta }}</flux:heading>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <flux:text class="text-sm">
                    {{ $acta->eleccion?->nombre }} · {{ __('casilla') }} {{ $acta->casilla?->clave_casilla ?? '—' }}
                </flux:text>
                @include('backoffice.partials.estado-acta', ['estado' => $acta->estado])
            </div>
        </header>

        @include('backoffice.partials.flash')

        {{-- Cotejo: capturas vs imagen --}}
        <flux:card>
            <flux:heading size="lg">{{ __('Cotejo: capturas vs acta/imagen') }}</flux:heading>

            <div class="mt-3 grid gap-4 lg:grid-cols-2">
                <div>
                    <div class="overflow-x-auto">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column>{{ __('Intento') }}</flux:table.column>
                                <flux:table.column>{{ __('Capturista') }}</flux:table.column>
                                <flux:table.column align="end">{{ __('Total calculado') }}</flux:table.column>
                                <flux:table.column>{{ __('Datos') }}</flux:table.column>
                            </flux:table.columns>

                            <flux:table.rows>
                                @foreach ($capturas as $captura)
                                    <flux:table.row :key="$captura->id">
                                        <flux:table.cell class="font-medium">{{ $captura->intento }}</flux:table.cell>
                                        <flux:table.cell><flux:text class="text-xs">{{ $captura->usuario?->username ?? '—' }}</flux:text></flux:table.cell>
                                        <flux:table.cell align="end" class="font-mono">{{ $totales[$captura->intento] ?? '—' }}</flux:table.cell>
                                        <flux:table.cell class="font-mono text-xs">{{ json_encode($captura->datos, JSON_UNESCAPED_UNICODE) }}</flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </div>

                    @if ($comparaciones->isNotEmpty())
                        @php
                            $diferencias = collect();

                            foreach ($comparaciones as $comparacion) {
                                if (! $comparacion->iguales()) {
                                    $diferencias = $diferencias->merge($comparacion->detalles['diferencias'] ?? []);
                                }
                            }
                        @endphp

                        @if ($diferencias->isNotEmpty())
                            <flux:callout color="red" icon="exclamation-triangle" :heading="__('Diferencias detectadas')" class="mt-4">
                                <ul class="list-inside list-disc space-y-1 text-sm">
                                    @foreach ($diferencias as $dif)
                                        <li>
                                            {{ $dif['campo'] }}: {{ __('captura A') }} = {{ $dif['captura_a'] }} vs {{ __('B') }} = {{ $dif['captura_b'] }}
                                        </li>
                                    @endforeach
                                </ul>
                            </flux:callout>
                        @endif
                    @endif
                </div>

                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                    <flux:heading size="base">{{ __('Imagen del acta') }}</flux:heading>
                    @if ($imagen)
                        <img src="{{ route('backoffice.actas.imagen.show', [$acta, $imagen]) }}" alt="{{ __('Acta') }} {{ $acta->clave_acta }}"
                             class="mt-2 max-h-96 w-full rounded object-contain">
                        <flux:text class="mt-2 font-mono text-[10px]">{{ __('SHA-256') }}: {{ $imagen->hash_sha256 }}</flux:text>
                    @else
                        <flux:text class="mt-2 text-sm">{{ __('El acta no tiene imagen registrada.') }}</flux:text>
                    @endif
                </div>
            </div>
        </flux:card>

        {{-- Resolución --}}
        <form method="POST" action="{{ route('backoffice.validacion.resolver', $acta) }}">
            <flux:card class="grid max-w-3xl gap-5">
                @csrf

                <flux:select name="tipificacion" :label="__('Tipificación')" required>
                    @foreach ($tipificaciones as $tipificacion)
                        <option value="{{ $tipificacion }}">{{ $tipificacion }}</option>
                    @endforeach
                </flux:select>

                <flux:radio.group name="decision" :label="__('Decisión de contabilización')">
                    <flux:radio value="no_contabilizada" checked required>
                        {{ __('No contabilizada (se publica pero no suma — CP-08)') }}
                    </flux:radio>
                    <flux:radio value="contabilizada" required>
                        {{ __('Contabilizada') }}
                        @if ($puedeAutorizar === false)
                            <flux:text class="text-xs">({{ __('requiere autorización de coordinación si hubo discrepancia') }})</flux:text>
                        @endif
                    </flux:radio>
                </flux:radio.group>

                @if ($coordinadores->isNotEmpty())
                    <flux:select
                        name="coordinador_id"
                        :label="__('Autorización excepcional (Coordinación de Validación)')"
                        :description="__('Obligatoria para contabilizar tras discrepancia.')"
                        placeholder="{{ __('— sin autorización —') }}"
                    >
                        @foreach ($coordinadores as $coordinador)
                            <option value="{{ $coordinador->id }}">{{ $coordinador->nombre_completo }} ({{ $coordinador->username }})</option>
                        @endforeach
                    </flux:select>
                @endif

                <flux:textarea
                    name="resolucion"
                    :label="__('Resolución del cotejo')"
                    maxlength="2000"
                    rows="3"
                    required
                    :placeholder="__('Describe el resultado del cotejo con el acta/imagen conforme al PTO…')"
                />

                <div>
                    <flux:button type="submit" variant="primary" icon="check-circle">
                        {{ __('Resolver validación') }}
                    </flux:button>
                </div>
            </flux:card>
        </form>
    </div>
</x-layouts::app>
