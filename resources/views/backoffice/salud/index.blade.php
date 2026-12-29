<x-layouts::app title="Salud del sistema — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.dashboard') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Backoffice</a>
            <h1 class="mt-1 text-2xl font-semibold text-neutral-900 dark:text-white">Salud del sistema</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Dashboard de jornada (Fase 6, §4.11): diagnóstico agregado de BD, migraciones, inmutabilidad en
                base de datos, almacenamiento, caché, tokens y muestra de integridad SHA-256. Misma fuente que
                <code>sistema:salud</code>. Generado: {{ $diagnostico['generado'] }}
            </p>
        </header>

        @include('backoffice.partials.flash')

        @if (config('prep.simulado'))
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">
                <strong>[SIMULADO]</strong> Ambiente de desarrollo/QA con datos sintéticos (RD-059/RD-063).
            </div>
        @endif

        @php
            $badge = match ($diagnostico['estado']) {
                'ok' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
                'degradado' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
                default => 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
            };
        @endphp

        <div class="flex items-center gap-3">
            <span class="rounded-full px-4 py-1.5 text-sm font-semibold {{ $badge }}">
                Estado global: {{ strtoupper($diagnostico['estado']) }}
            </span>
            <span class="text-xs text-neutral-400">
                Códigos de referencia (CLI): 0 ok · 1 degradado · 2 crítico
            </span>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($diagnostico['checks'] as $check)
                @php
                    $chip = match ($check['estado']) {
                        'ok' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
                        'degradado' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
                        default => 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
                    };
                @endphp
                <div class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-medium text-neutral-900 dark:text-white">{{ $check['nombre'] }}</h2>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $chip }}">{{ strtoupper($check['estado']) }}</span>
                    </div>
                    <p class="mt-2 text-sm text-neutral-500 dark:text-neutral-400">{{ $check['detalle'] }}</p>
                </div>
            @endforeach
        </div>

        @if (is_array($diagnostico['corte']) && $diagnostico['corte'] !== [])
            <section class="space-y-2">
                <h2 class="text-lg font-semibold text-neutral-900 dark:text-white">Último corte por elección</h2>
                <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-neutral-200 text-xs uppercase text-neutral-400 dark:border-neutral-700">
                            <tr>
                                <th class="px-4 py-2">Elección</th>
                                <th class="px-4 py-2">Corte</th>
                                <th class="px-4 py-2">Etiqueta</th>
                                <th class="px-4 py-2">Estado</th>
                                <th class="px-4 py-2">Generado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-100 dark:divide-neutral-800">
                            @foreach ($diagnostico['corte'] as $clave => $datos)
                                <tr>
                                    <td class="px-4 py-2 font-medium text-neutral-900 dark:text-white">{{ $clave }}</td>
                                    <td class="px-4 py-2">#{{ $datos['id'] }} (n.º {{ $datos['numero_corte'] }})</td>
                                    <td class="px-4 py-2">{{ $datos['etiqueta'] }}</td>
                                    <td class="px-4 py-2">{{ $datos['estado'] }}</td>
                                    <td class="px-4 py-2">{{ $datos['fecha_hora'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <p class="text-xs text-neutral-400">
            Respuesta a alertas y procedimientos: <code>docs/RUNBOOK.md</code>. Verificación profunda de hashes:
            <code>php artisan prep:verificar-hashes --muestra=200</code>.
        </p>
    </div>
</x-layouts::app>
