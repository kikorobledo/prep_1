<x-layouts::app :title="'Captura '.$acta->clave_acta.' — Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.captura.cola') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Cola de captura</a>
            <h1 class="mt-1 font-mono text-xl font-semibold text-neutral-900 dark:text-white">{{ $acta->clave_acta }}</h1>
            <p class="mt-1 text-sm text-neutral-500">
                {{ $acta->eleccion?->nombre }} · intento <strong>{{ $intento }}</strong>
                @if ($ciega)
                    <span class="ml-2 rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-200">
                        CAPTURA CIEGA — no se muestran datos de capturas previas (PTO)
                    </span>
                @endif
            </p>
        </header>

        @include('backoffice.partials.flash')

        <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <h2 class="mb-3 font-medium">Identificación de la casilla (solo datos de identificación)</h2>
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div><dt class="text-neutral-500">Casilla</dt><dd class="font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Tipo</dt><dd>{{ $acta->tipo_acta }}</dd></div>
                <div><dt class="text-neutral-500">Modalidad</dt><dd>{{ $acta->casilla?->modalidad ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Municipio</dt><dd>{{ $acta->casilla?->municipio?->nombre ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Sección</dt><dd>{{ $acta->casilla?->seccion?->numero ?? '—' }}</dd></div>
                <div><dt class="text-neutral-500">Lista nominal</dt><dd>{{ $acta->casilla?->lista_nominal ?? '—' }}</dd></div>
            </dl>
        </section>

        <form method="POST" action="{{ route('backoffice.captura.guardar', $acta) }}" class="grid max-w-3xl gap-5 rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            @csrf

            <div>
                <h2 class="mb-3 font-medium">Votos por opción</h2>
                <div class="grid gap-2">
                    @foreach ($opciones as $opcion)
                        <label class="flex items-center justify-between gap-4 rounded-lg border border-neutral-200 px-3 py-2 text-sm dark:border-neutral-700">
                            <span>{{ $opcion->nombre }} <span class="text-xs text-neutral-400">({{ $opcion->tipo }})</span></span>
                            <input type="number" name="votos[{{ $opcion->id }}]" min="0" step="1" value="0" required
                                   class="w-28 rounded-lg border border-neutral-300 px-2 py-1 text-right text-sm dark:border-neutral-600 dark:bg-neutral-800">
                        </label>
                    @endforeach
                    @if ($opciones->isEmpty())
                        <p class="text-sm text-neutral-500">
                            Sin catálogo de opciones para esta elección. En desarrollo: <code>php artisan db:seed --class=DemoOperativaSeeder</code>.
                        </p>
                    @endif
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium">No registradas</label>
                    <input type="number" name="no_registradas" min="0" step="1" value="0" required
                           class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Nulos</label>
                    <input type="number" name="nulos" min="0" step="1" value="0" required
                           class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                </div>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">Observaciones (opcional)</label>
                <textarea name="observaciones" maxlength="1000" rows="2"
                          placeholder="p. ej. divergencia letra-número en casilla…"
                          class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800"></textarea>
            </div>

            <div class="flex items-center gap-3">
                <button class="rounded-lg bg-neutral-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                    Enviar captura (intento {{ $intento }})
                </button>
                <span class="text-xs text-neutral-400">Al enviar se ejecuta la comparación automática con la captura anterior.</span>
            </div>
        </form>
    </div>
</x-layouts::app>