<x-layouts::app title="Cobertura territorial — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-neutral-900 dark:text-white">Cobertura territorial</h1>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Gate previo a publicación (D-09): todo municipio del catálogo debe tener casillas.
                    Previene el hallazgo CHERÁN (H-02/DB-01).
                </p>
            </div>
            @if ($consistente)
                <span class="rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800 dark:bg-green-900 dark:text-green-200">
                    Cobertura consistente
                </span>
            @else
                <span class="rounded-full bg-red-100 px-3 py-1 text-sm font-medium text-red-800 dark:bg-red-900 dark:text-red-200">
                    Cobertura inconsistente
                </span>
            @endif
        </header>

        @if ($sinCasillas->isNotEmpty())
            <div class="rounded-xl border border-red-300 bg-red-50 p-4 dark:border-red-700 dark:bg-red-950">
                <h2 class="font-medium text-red-800 dark:text-red-200">Municipios sin casillas ({{ $sinCasillas->count() }})</h2>
                <ul class="mt-2 list-inside list-disc text-sm text-red-700 dark:text-red-300">
                    @foreach ($sinCasillas as $m)
                        <li>{{ $m->id_municipio }} — {{ $m->nombre }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutral-200 bg-neutral-50 text-neutral-600 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">
                    <tr>
                        <th class="px-4 py-2">ID municipio</th>
                        <th class="px-4 py-2">Nombre</th>
                        <th class="px-4 py-2 text-right">Casillas</th>
                        <th class="px-4 py-2 text-right">Actas esperadas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($cobertura as $fila)
                        <tr class="{{ $fila->casillas === 0 ? 'bg-red-50 dark:bg-red-950' : '' }}">
                            <td class="px-4 py-2">{{ $fila->id_municipio }}</td>
                            <td class="px-4 py-2">{{ $fila->nombre }}</td>
                            <td class="px-4 py-2 text-right">{{ $fila->casillas }}</td>
                            <td class="px-4 py-2 text-right">{{ $fila->actas_esperadas }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-6 text-center text-neutral-500">
                                Catálogo vacío: importe los municipios con <code>php artisan catalog:import municipios ...</code>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <p class="text-xs text-neutral-400 dark:text-neutral-500">
            [ABIERTO-01] La regla de cobertura de CHERÁN (ID 24) debe ratificarse con DEOE/COTAPREP antes del Gate 0.
        </p>
    </div>
</x-layouts::app>