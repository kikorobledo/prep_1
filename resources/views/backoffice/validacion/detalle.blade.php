<x-layouts::app :title="'Validación '.$acta->clave_acta.' — Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.validacion.cola') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Validación</a>
            <h1 class="mt-1 font-mono text-xl font-semibold text-neutral-900 dark:text-white">{{ $acta->clave_acta }}</h1>
            <p class="mt-1 text-sm text-neutral-500">
                {{ $acta->eleccion?->nombre }} · casilla {{ $acta->casilla?->clave_casilla ?? '—' }} ·
                estado <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs dark:bg-neutral-700">{{ $acta->estado }}</span>
            </p>
        </header>

        @include('backoffice.partials.flash')

        {{-- Cotejo: capturas vs imagen --}}
        <section class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <h2 class="mb-3 font-medium">Cotejo: capturas vs acta/imagen</h2>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs text-neutral-500">
                            <tr>
                                <th class="px-3 py-2">Intento</th>
                                <th class="px-3 py-2">Capturista</th>
                                <th class="px-3 py-2 text-right">Total calculado</th>
                                <th class="px-3 py-2">Datos</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                            @foreach ($capturas as $captura)
                                <tr>
                                    <td class="px-3 py-2 font-medium">{{ $captura->intento }}</td>
                                    <td class="px-3 py-2 text-xs">{{ $captura->usuario?->username ?? '—' }}</td>
                                    <td class="px-3 py-2 text-right font-mono">{{ $totales[$captura->intento] ?? '—' }}</td>
                                    <td class="px-3 py-2 font-mono text-xs">{{ json_encode($captura->datos, JSON_UNESCAPED_UNICODE) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if ($comparaciones->isNotEmpty())
                        <h3 class="mb-2 mt-4 text-sm font-medium">Diferencias detectadas</h3>
                        <ul class="space-y-1 text-sm">
                            @foreach ($comparaciones as $comparacion)
                                @if (! $comparacion->iguales())
                                    @foreach ($comparacion->detalles['diferencias'] ?? [] as $dif)
                                        <li class="text-red-700 dark:text-red-300">
                                            {{ $dif['campo'] }}: captura A = {{ $dif['captura_a'] }} vs B = {{ $dif['captura_b'] }}
                                        </li>
                                    @endforeach
                                @endif
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="rounded-lg border border-neutral-200 p-3 dark:border-neutral-700">
                    <h3 class="mb-2 text-sm font-medium">Imagen del acta</h3>
                    @if ($imagen)
                        <img src="{{ route('backoffice.actas.imagen.show', [$acta, $imagen]) }}" alt="Acta {{ $acta->clave_acta }}"
                             class="max-h-96 w-full rounded object-contain">
                        <p class="mt-2 font-mono text-[10px] text-neutral-400">SHA-256: {{ $imagen->hash_sha256 }}</p>
                    @else
                        <p class="text-sm text-neutral-500">El acta no tiene imagen registrada.</p>
                    @endif
                </div>
            </div>
        </section>

        {{-- Resolución --}}
        <form method="POST" action="{{ route('backoffice.validacion.resolver', $acta) }}" class="grid max-w-3xl gap-5 rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            @csrf

            <div>
                <label class="mb-1 block text-sm font-medium">Tipificación</label>
                <select name="tipificacion" required class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                    @foreach ($tipificaciones as $tipificacion)
                        <option value="{{ $tipificacion }}">{{ $tipificacion }}</option>
                    @endforeach
                </select>
            </div>

            <fieldset>
                <legend class="mb-2 text-sm font-medium">Decisión de contabilización</legend>
                <label class="mr-6 text-sm">
                    <input type="radio" name="decision" value="no_contabilizada" checked required>
                    No contabilizada (se publica pero no suma — CP-08)
                </label>
                <label class="text-sm">
                    <input type="radio" name="decision" value="contabilizada" required>
                    Contabilizada
                    @if ($puedeAutorizar === false)
                        <span class="text-xs text-neutral-400">(requiere autorización de coordinación si hubo discrepancia)</span>
                    @endif
                </label>
            </fieldset>

            @if ($coordinadores->isNotEmpty())
                <div>
                    <label class="mb-1 block text-sm font-medium">
                        Autorización excepcional (Coordinación de Validación)
                        <span class="font-normal text-neutral-400">— obligatoria para contabilizar tras discrepancia</span>
                    </label>
                    <select name="coordinador_id" class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                        <option value="">— sin autorización —</option>
                        @foreach ($coordinadores as $coordinador)
                            <option value="{{ $coordinador->id }}">{{ $coordinador->nombre_completo }} ({{ $coordinador->username }})</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label class="mb-1 block text-sm font-medium">Resolución del cotejo</label>
                <textarea name="resolucion" maxlength="2000" rows="3" required
                          placeholder="Describe el resultado del cotejo con el acta/imagen conforme al PTO…"
                          class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800"></textarea>
            </div>

            <div>
                <button class="rounded-lg bg-neutral-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                    Resolver validación
                </button>
            </div>
        </form>
    </div>
</x-layouts::app>