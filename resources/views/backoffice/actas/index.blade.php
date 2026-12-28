<x-layouts::app title="Actas — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-neutral-900 dark:text-white">Actas PREP</h1>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Ciclo de vida de las actas: acopio → digitalización → captura → verificación → validación → publicación.
                </p>
            </div>
            <a href="{{ route('backoffice.acopio.formulario') }}"
               class="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                Recibir acta (acopio CATD)
            </a>
        </header>

        @include('backoffice.partials.flash')

        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-500">Elección</label>
                <select name="eleccion" class="rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                    <option value="">Todas</option>
                    @foreach ($elecciones as $eleccion)
                        <option value="{{ $eleccion->id }}" @selected(request('eleccion') == $eleccion->id)>{{ $eleccion->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-500">Estado</label>
                <select name="estado" class="rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                    <option value="">Todos</option>
                    @foreach ($estados as $estado)
                        <option value="{{ $estado }}" @selected(request('estado') === $estado)>{{ $estado }}</option>
                    @endforeach
                </select>
            </div>
            <button class="rounded-lg border border-neutral-300 px-4 py-2 text-sm hover:bg-neutral-100 dark:border-neutral-600 dark:hover:bg-neutral-800">
                Filtrar
            </button>
        </form>

        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutral-200 bg-neutral-50 text-neutral-600 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">
                    <tr>
                        <th class="px-4 py-2">Clave acta</th>
                        <th class="px-4 py-2">Elección</th>
                        <th class="px-4 py-2">Casilla</th>
                        <th class="px-4 py-2">Tipo</th>
                        <th class="px-4 py-2">Estado</th>
                        <th class="px-4 py-2">Contabilizada</th>
                        <th class="px-4 py-2">Acopio</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($actas as $acta)
                        <tr class="hover:bg-neutral-50 dark:hover:bg-neutral-800">
                            <td class="px-4 py-2">
                                <a href="{{ route('backoffice.actas.detalle', $acta) }}" class="font-mono text-xs text-blue-700 hover:underline dark:text-blue-300">
                                    {{ $acta->clave_acta }}
                                </a>
                                @if ($acta->esFueraDeCatalogo())
                                    <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-200">fuera de catálogo</span>
                                @endif
                            </td>
                            <td class="px-4 py-2">{{ $acta->eleccion?->clave }}</td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $acta->casilla?->clave_casilla ?? '—' }}</td>
                            <td class="px-4 py-2">{{ $acta->tipo_acta }}</td>
                            <td class="px-4 py-2">
                                <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs dark:bg-neutral-700">{{ $acta->estado }}</span>
                            </td>
                            <td class="px-4 py-2">
                                @if ($acta->contabilizada === null)
                                    <span class="text-neutral-400">pendiente</span>
                                @else
                                    <span class="{{ $acta->contabilizada ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300' }}">
                                        {{ $acta->contabilizada ? 'SÍ' : 'NO' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-xs text-neutral-500">{{ $acta->fecha_acopio?->format('d-m-Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-neutral-500">
                                Sin actas. Reciba la primera con «Recibir acta (acopio CATD)».
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>{{ $actas->links() }}</div>
    </div>
</x-layouts::app>