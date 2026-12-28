<x-layouts::app title="Acopio CATD — Backoffice PREP">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <a href="{{ route('backoffice.actas.index') }}" class="text-sm text-blue-700 hover:underline dark:text-blue-300">← Actas</a>
            <h1 class="mt-1 text-2xl font-semibold text-neutral-900 dark:text-white">Recepción y acopio (CATD)</h1>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Registro de actas recibidas con fecha y hora (Bitácora de Acopio → oltp_eventos_trazabilidad).
                El acta fuera de catálogo se publica con tratamiento separado (D-03/CP-08).
            </p>
        </header>

        @include('backoffice.partials.flash')

        <form method="POST" action="{{ route('backoffice.acopio.guardar') }}" class="grid max-w-3xl gap-5 rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            @csrf

            <fieldset>
                <legend class="mb-2 text-sm font-medium">Modo de recepción</legend>
                <label class="mr-6 text-sm">
                    <input type="radio" name="modo" value="catalogo" checked onchange="document.getElementById('modo-catalogo').style.display='block';document.getElementById('modo-fuera').style.display='none';">
                    Acta del catálogo (acta esperada)
                </label>
                <label class="text-sm">
                    <input type="radio" name="modo" value="fuera_catalogo" onchange="document.getElementById('modo-catalogo').style.display='none';document.getElementById('modo-fuera').style.display='block';">
                    Acta fuera de catálogo
                </label>
            </fieldset>

            <div id="modo-catalogo">
                <label class="mb-1 block text-sm font-medium">Acta esperada recibida</label>
                <select name="acta_esperada_id" class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                    <option value="">— seleccione —</option>
                    @foreach ($esperadas as $esperada)
                        <option value="{{ $esperada->id }}">
                            {{ $esperada->eleccion?->clave }} · {{ $esperada->tipo_acta }} · casilla {{ $esperada->casilla?->clave_casilla }}
                            ({{ $esperada->casilla?->municipio?->nombre }})
                        </option>
                    @endforeach
                </select>
                @if ($esperadas->isEmpty())
                    <p class="mt-1 text-xs text-neutral-500">
                        No hay actas esperadas pendientes. El catálogo de actas esperadas se carga por ETL desde fuentes oficiales
                        (o con el seed de simulación <code>php artisan db:seed --class=DemoOperativaSeeder</code> en desarrollo).
                    </p>
                @endif
            </div>

            <div id="modo-fuera" style="display:none" class="grid gap-3">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Elección</label>
                        <select name="election_id" class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                            @foreach ($elecciones as $eleccion)
                                <option value="{{ $eleccion->id }}">{{ $eleccion->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Tipo de acta</label>
                        <select name="tipo_acta" class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                            <option value="MR">MR</option>
                            <option value="RP">RP</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Ubicación descriptiva (captura manual)</label>
                    <input type="text" name="ubicacion_descriptiva" maxlength="500" placeholder="p. ej. Casilla no catalogada, ingreso por Villa Hidalgo…"
                           class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Observaciones</label>
                    <textarea name="observaciones" maxlength="1000" rows="2" class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800"></textarea>
                </div>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">Fecha y hora de acopio (opcional; por defecto ahora)</label>
                <input type="datetime-local" name="fecha_acopio" class="rounded-lg border border-neutral-300 px-3 py-2 text-sm dark:border-neutral-600 dark:bg-neutral-800">
            </div>

            <div>
                <button class="rounded-lg bg-neutral-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900">
                    Registrar acopio
                </button>
            </div>
        </form>
    </div>
</x-layouts::app>