<x-layouts::app title="Acopio CATD — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.actas.index')" icon="arrow-left" wire:navigate>
                {{ __('Actas') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1">{{ __('Recepción y acopio (CATD)') }}</flux:heading>
            <flux:subheading>
                {{ __('Registro de actas recibidas con fecha y hora (Bitácora de Acopio → oltp_eventos_trazabilidad). El acta fuera de catálogo se publica con tratamiento separado (D-03/CP-08).') }}
            </flux:subheading>
        </header>

        @include('backoffice.partials.flash')

        <form method="POST" action="{{ route('backoffice.acopio.guardar') }}">
            <flux:card class="grid max-w-3xl gap-5">
                @csrf

                <div x-data="{ modo: '{{ old('modo', 'catalogo') }}' }">
                    <flux:radio.group name="modo" x-model="modo" :label="__('Modo de recepción')">
                        <flux:radio value="catalogo">{{ __('Acta del catálogo (acta esperada)') }}</flux:radio>
                        <flux:radio value="fuera_catalogo">{{ __('Acta fuera de catálogo') }}</flux:radio>
                    </flux:radio.group>

                    <div x-show="modo === 'catalogo'" class="mt-3">
                        <flux:select name="acta_esperada_id" :label="__('Acta esperada recibida')" placeholder="{{ __('— seleccione —') }}">
                            @foreach ($esperadas as $esperada)
                                <option value="{{ $esperada->id }}">
                                    {{ $esperada->eleccion?->clave }} · {{ $esperada->tipo_acta }} · {{ __('casilla') }} {{ $esperada->casilla?->clave_casilla }}
                                    ({{ $esperada->casilla?->municipio?->nombre }})
                                </option>
                            @endforeach
                        </flux:select>

                        @if ($esperadas->isEmpty())
                            <flux:text class="mt-1 text-xs">
                                {{ __('No hay actas esperadas pendientes. El catálogo de actas esperadas se carga por ETL desde fuentes oficiales (o con el seed de simulación') }}
                                <code>php artisan db:seed --class=DemoOperativaSeeder</code>
                                {{ __('en desarrollo).') }}
                            </flux:text>
                        @endif
                    </div>

                    <div x-show="modo === 'fuera_catalogo'" x-cloak class="mt-3 grid gap-3">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <flux:select name="election_id" :label="__('Elección')">
                                @foreach ($elecciones as $eleccion)
                                    <option value="{{ $eleccion->id }}">{{ $eleccion->nombre }}</option>
                                @endforeach
                            </flux:select>

                            <flux:select name="tipo_acta" :label="__('Tipo de acta')">
                                <option value="MR">MR</option>
                                <option value="RP">RP</option>
                            </flux:select>
                        </div>

                        <flux:input
                            name="ubicacion_descriptiva"
                            :label="__('Ubicación descriptiva (captura manual)')"
                            maxlength="500"
                            :placeholder="__('p. ej. Casilla no catalogada, ingreso por Villa Hidalgo…')"
                        />

                        <flux:textarea name="observaciones" :label="__('Observaciones')" maxlength="1000" rows="2" />
                    </div>
                </div>

                <flux:input
                    type="datetime-local"
                    name="fecha_acopio"
                    :label="__('Fecha y hora de acopio')"
                    :description="__('Opcional; por defecto ahora.')"
                    class="max-w-64"
                />

                <div>
                    <flux:button type="submit" variant="primary" icon="archive-box">
                        {{ __('Registrar acopio') }}
                    </flux:button>
                </div>
            </flux:card>
        </form>
    </div>
</x-layouts::app>
