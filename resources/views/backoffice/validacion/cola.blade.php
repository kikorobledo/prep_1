<x-layouts::app title="Validación — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.dashboard') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Backoffice</a>
            <h1 class="mt-1 text-2xl font-semibold text-neutral-900 dark:text-white">Actas en validación</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Discrepancias de captura remitidas a validación: cotejo con el acta/imagen y tipificación
                (la validación <strong>nunca</strong> altera el contenido del acta — CP-08).
            </p>
        </header>

        @include('backoffice.partials.flash')

        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutral-200 bg-neutral-50 text-neutral-600 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">
                    <tr>
                        <th class="px-4 py-2">Clave acta</th>
                        <th class="px-4 py-2">Elección</th>
                        <th class="px-4 py-2">Casilla</th>
                        <th class="px-4 py-2">Observaciones</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($actas as $acta)
                        <tr class="hover:bg-neutral-50 dark:hover:bg-neutral-800">
                            <td class="px-4 py-2 font-mono text-xs">{{ $acta->clave_acta }}</td>
                            <td class="px-4 py-2">{{ $acta->eleccion?->clave ?? '—' }}</td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</td>
                            <td class="max-w-xs truncate px-4 py-2 text-xs text-neutral-500">{{ $acta->observaciones ?? '—' }}</td>
                            <td class="px-4 py-2 text-right">
                                <a href="{{ route('backoffice.validacion.detalle', $acta) }}"
                                   class="rounded-lg bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                                    Cotejar y resolver
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-neutral-500">No hay actas en validación.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts::app>