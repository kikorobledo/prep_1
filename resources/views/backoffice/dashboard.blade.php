<x-layouts::app :title="$title ?? 'Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <h1 class="text-2xl font-semibold text-neutral-900 dark:text-white">Backoffice PREP</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Panel interno de operación (CATD / CCV / Coordinación). Fase 2 — núcleo operativo.
            </p>
        </header>

        @include('backoffice.partials.flash')

        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            @if (auth()->user()->segUsuario?->tienePermiso('actas.consultar'))
                <a href="{{ route('backoffice.actas.index') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Actas</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Ciclo de vida, cadena de custodia, capturas e imágenes.
                    </p>
                </a>
            @endif

            @if (auth()->user()->segUsuario?->tienePermiso('acopio.ejecutar'))
                <a href="{{ route('backoffice.acopio.formulario') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Acopio CATD</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Recepción de actas y bitácora de acopio.
                    </p>
                </a>
            @endif

            @if (auth()->user()->segUsuario?->tienePermiso('captura.ejecutar') && auth()->user()->segUsuario?->tieneRol('capturista'))
                <a href="{{ route('backoffice.captura.cola') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Captura</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Cola de captura redundante (intentos 2 y 3 ciegos).
                    </p>
                </a>
            @endif

            @if (auth()->user()->segUsuario?->tienePermiso('validacion.ejecutar'))
                <a href="{{ route('backoffice.validacion.cola') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Validación</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Discrepancias: cotejo con imagen y tipificación.
                    </p>
                </a>
            @endif

            @if (auth()->user()->segUsuario?->tienePermiso('actas.consultar'))
                <a href="{{ route('backoffice.incidencias.index') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Incidencias</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Reporte y resolución de supuestos no regular.
                    </p>
                </a>
            @endif

            <a href="{{ route('backoffice.catalogos.cobertura') }}"
               class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                <h2 class="font-medium text-neutral-900 dark:text-white">Cobertura territorial</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Gate previo a publicación (D-09, hallazgo CHERÁN).
                </p>
            </a>

            @if (auth()->user()->segUsuario?->tienePermiso('publicacion.ejecutar'))
                <a href="{{ route('backoffice.publicacion.index') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Publicación y cortes</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Pipeline de publicación, paquete 18.5 con hashes y API pública.
                    </p>
                </a>
            @else
                <a href="{{ route('backoffice.publicacion.index') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Publicación y cortes</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Consulta de cortes publicados (Fase 3).
                    </p>
                </a>
            @endif

            @if (auth()->user()->segUsuario?->tienePermiso('operacion.monitoreo'))
                <a href="{{ route('backoffice.salud') }}"
                   class="rounded-xl border border-neutral-200 p-5 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600">
                    <h2 class="font-medium text-neutral-900 dark:text-white">Salud del sistema</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Dashboard de jornada: BD, inmutabilidad, integridad de hashes y cortes (Fase 6).
                    </p>
                </a>
            @endif
        </div>

        @if (auth()->user()?->segUsuario)
            <p class="text-xs text-neutral-400 dark:text-neutral-500">
                Sesión: {{ auth()->user()->segUsuario->nombre_completo }}
                ({{ auth()->user()->segUsuario->username }}) ·
                roles: {{ auth()->user()->segUsuario->roles->pluck('clave')->join(', ') }}
            </p>
        @endif
    </div>
</x-layouts::app>