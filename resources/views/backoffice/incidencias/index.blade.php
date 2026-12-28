<x-layouts::app title="Incidencias — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.dashboard') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Backoffice</a>
            <h1 class="mt-1 text-2xl font-semibold text-neutral-900 dark:text-white">Incidencias operativas</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Supuestos no regular del acta (plan §2.2, Anexo 13 RE num. 31): paquete no entregado, casilla no instalada,
                divergencia letra-número, imagen dañada, etc.
            </p>
        </header>

        @include('backoffice.partials.flash')

        @if (auth()->user()->segUsuario?->tienePermiso('actas.consultar'))
            <form method="POST" action="{{ route('backoffice.incidencias.store') }}" class="grid max-w-4xl gap-3 rounded-xl border border-neutral-200 p-5 sm:grid-cols-4 dark:border-neutral-700">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-medium text-neutral-500">Acta (opcional)</label>
                    <input type="number" name="acta_id" min="1" placeholder="id"
                           class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-neutral-500">Tipo</label>
                    <select name="tipo" required class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                        @foreach ($tipos as $tipo)
                            <option value="{{ $tipo }}">{{ $tipo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-neutral-500">Descripción</label>
                    <input type="text" name="descripcion" required maxlength="2000"
                           class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                </div>
                <div class="sm:col-span-4">
                    <button class="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                        Reportar
                    </button>
                </div>
            </form>
        @endif

        <form method="GET" class="flex items-end gap-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-500">Estado</label>
                <select name="estado" class="rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                    <option value="">Todas</option>
                    <option value="abierta" @selected(request('estado') === 'abierta')>abierta</option>
                    <option value="en_proceso" @selected(request('estado') === 'en_proceso')>en_proceso</option>
                    <option value="resuelta" @selected(request('estado') === 'resuelta')>resuelta</option>
                </select>
            </div>
            <button class="rounded-lg border border-neutral-300 px-4 py-2 text-sm hover:bg-neutral-100 dark:border-neutral-600 dark:hover:bg-neutral-800">Filtrar</button>
        </form>

        <div class="space-y-3">
            @forelse ($incidencias as $incidencia)
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="rounded bg-neutral-100 px-2 py-0.5 text-xs font-medium dark:bg-neutral-700">#{{ $incidencia->id }}</span>
                        <span class="rounded bg-neutral-100 px-2 py-0.5 text-xs dark:bg-neutral-700">{{ $incidencia->tipo }}</span>
                        <span class="text-xs {{ $incidencia->estado === 'resuelta' ? 'text-green-700 dark:text-green-300' : 'text-amber-700 dark:text-amber-300' }}">{{ $incidencia->estado }}</span>
                        @if ($incidencia->acta)
                            <a href="{{ route('backoffice.actas.detalle', $incidencia->acta) }}" class="font-mono text-xs text-blue-700 hover:underline dark:text-blue-300">
                                {{ $incidencia->acta->clave_acta }}
                            </a>
                        @endif
                        <span class="ml-auto text-xs text-neutral-400">
                            reportó {{ $incidencia->reportadoPor?->username ?? '—' }} · {{ $incidencia->fecha_reporte?->format('d-m-Y H:i') }}
                            @if ($incidencia->resuelta_por)
                                · resolvió {{ $incidencia->resueltaPor?->username }}
                            @endif
                        </span>
                    </div>
                    <p class="mt-2 text-sm">{{ $incidencia->descripcion }}</p>
                    @if ($incidencia->estado !== 'resuelta' && auth()->user()->segUsuario?->tienePermiso('acopio.ejecutar'))
                        <form method="POST" action="{{ route('backoffice.incidencias.resolver', $incidencia) }}" class="mt-2">
                            @csrf
                            <button class="rounded-lg border border-neutral-300 px-3 py-1.5 text-xs hover:bg-neutral-100 dark:border-neutral-600 dark:hover:bg-neutral-800">
                                Marcar resuelta
                            </button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-sm text-neutral-500">Sin incidencias.</p>
            @endforelse
        </div>

        <div>{{ $incidencias->links() }}</div>
    </div>
</x-layouts::app>