<x-layouts::app :title="'Captura '.$acta->clave_acta.' — Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:link :href="route('backoffice.captura.cola')" icon="arrow-left" wire:navigate>
                {{ __('Cola de captura') }}
            </flux:link>
            <flux:heading size="xl" class="mt-1 font-mono">{{ $acta->clave_acta }}</flux:heading>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <flux:text class="text-sm">
                    {{ $acta->eleccion?->nombre }} · {{ __('intento') }} <strong>{{ $intento }}</strong>
                </flux:text>
                @if ($ciega)
                    <flux:badge color="amber" size="sm">
                        {{ __('CAPTURA CIEGA — no se muestran datos de capturas previas (PTO)') }}
                    </flux:badge>
                @endif
            </div>
        </header>

        @include('backoffice.partials.flash')

        <flux:card>
            <flux:heading size="lg">{{ __('Identificación de la casilla (solo datos de identificación)') }}</flux:heading>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Casilla') }}</dt><dd class="font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Tipo') }}</dt><dd>{{ $acta->tipo_acta }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Modalidad') }}</dt><dd>{{ $acta->casilla?->modalidad ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Municipio') }}</dt><dd>{{ $acta->casilla?->municipio?->nombre ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Sección') }}</dt><dd>{{ $acta->casilla?->seccion?->numero ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Lista nominal') }}</dt><dd>{{ $acta->casilla?->lista_nominal ?? '—' }}</dd></div>
            </dl>
        </flux:card>

        <form method="POST" action="{{ route('backoffice.captura.guardar', $acta) }}">
            <flux:card class="grid max-w-3xl gap-5">
                @csrf

                <div>
                    <flux:heading size="lg">{{ __('Votos por opción') }}</flux:heading>
                    <div class="mt-3 grid gap-2">
                        @foreach ($opciones as $opcion)
                            <div class="flex items-center justify-between gap-4 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                                <span>
                                    {{ $opcion->nombre }}
                                    <flux:text class="text-xs">({{ $opcion->tipo }})</flux:text>
                                </span>
                                <flux:input
                                    type="number"
                                    :name="'votos['.$opcion->id.']'"
                                    min="0"
                                    step="1"
                                    value="0"
                                    required
                                    class="w-28 text-end"
                                />
                            </div>
                        @endforeach

                        @if ($opciones->isEmpty())
                            <flux:text class="text-sm">
                                {{ __('Sin catálogo de opciones para esta elección. En desarrollo:') }}
                                <code>php artisan db:seed --class=DemoOperativaSeeder</code>.
                            </flux:text>
                        @endif
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input type="number" name="no_registradas" :label="__('No registradas')" min="0" step="1" value="0" required />
                    <flux:input type="number" name="nulos" :label="__('Nulos')" min="0" step="1" value="0" required />
                </div>

                <flux:textarea
                    name="observaciones"
                    :label="__('Observaciones (opcional)')"
                    maxlength="1000"
                    rows="2"
                    :placeholder="__('p. ej. divergencia letra-número en casilla…')"
                />

                <div class="flex items-center gap-3">
                    <flux:button type="submit" variant="primary" icon="paper-airplane">
                        {{ __('Enviar captura (intento :n)', ['n' => $intento]) }}
                    </flux:button>
                    <flux:text class="text-xs">
                        {{ __('Al enviar se ejecuta la comparación automática con la captura anterior.') }}
                    </flux:text>
                </div>
            </flux:card>
        </form>
    </div>
</x-layouts::app>
