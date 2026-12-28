<x-layouts::app title="Captura — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.dashboard') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Backoffice</a>
            <h1 class="mt-1 text-2xl font-semibold text-neutral-900 dark:text-white">Cola de captura</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Captura redundante (PTO/CP-09): los intentos 2 y 3 son <strong>ciegos</strong> — el formulario nunca muestra
                capturas previas ni puede repetir al capturista del intento anterior (trigger en BD como última línea).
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
                        <th class="px-4 py-2">Estado</th>
                        <th class="px-4 py-2">Intento</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($actas as $acta)
                        <tr class="hover:bg-neutral-50 dark:hover:bg-neutral-800">
                            <td class="px-4 py-2 font-mono text-xs">{{ $acta->clave_acta }}</td>
                            <td class="px-4 py-2">{{ $acta->eleccion?->clave ?? '—' }}</td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</td>
                            <td class="px-4 py-2">
                                <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs dark:bg-neutral-700">{{ $acta->estado }}</span>
                            </td>
                            <td class="px-4 py-2 font-medium">{{ $intentos[$acta->id] ?? '?' }}</td>
                            <td class="px-4 py-2 text-right">
                                <a href="{{ route('backoffice.captura.formulario', $acta) }}"
                                   class="rounded-lg bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                                    Capturar
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-6 text-center text-neutral-500">
                                No hay actas capturables por usted en este momento.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts::app>