<x-layouts::app :title="$title ?? 'Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <h1 class="text-2xl font-semibold text-neutral-900 dark:text-white">Backoffice PREP</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Panel interno de operación (CATD / CCV / Coordinación). Fase 1 — esqueleto.
            </p>
        </header>

        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            <a href="{{ route('backoffice.catalogos.cobertura') }}"
               class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                <h2 class="font-medium text-neutral-900 dark:text-white">Cobertura territorial</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Casillas y actas esperadas por municipio. Gate previo a publicación (D-09).
                </p>
            </a>

            <div class="rounded-xl border border-dashed border-neutral-300 p-5 dark:border-neutral-600">
                <h2 class="font-medium text-neutral-400 dark:text-neutral-500">Captura y verificación</h2>
                <p class="mt-1 text-sm text-neutral-400 dark:text-neutral-500">Fase 2 — núcleo operativo.</p>
            </div>

            <div class="rounded-xl border border-dashed border-neutral-300 p-5 dark:border-neutral-600">
                <h2 class="font-medium text-neutral-400 dark:text-neutral-500">Publicación y cortes</h2>
                <p class="mt-1 text-sm text-neutral-400 dark:text-neutral-500">Fase 3 — pipeline y Formato 18.5.</p>
            </div>
        </div>

        @if (auth()->user()?->segUsuario)
            <p class="text-xs text-neutral-400 dark:text-neutral-500">
                Sesión: {{ auth()->user()->segUsuario->nombre_completo }}
                ({{ auth()->user()->segUsuario->username }})
            </p>
        @endif
    </div>
</x-layouts::app>