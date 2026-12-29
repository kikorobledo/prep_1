<x-layouts::app :title="$title ?? 'Backoffice PREP'">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <header>
            <flux:heading size="xl">Backoffice PREP</flux:heading>
            <flux:subheading>
                Panel interno de operación (CATD / CCV / Coordinación). Núcleo operativo y pipeline de publicación.
            </flux:subheading>
        </header>

        @include('backoffice.partials.flash')

        @if (config('prep.simulado'))
            <flux:callout color="amber" icon="beaker" heading="{{ __('[SIMULADO] Ambiente de desarrollo/QA') }}">
                {{ __('Datos sintéticos marcados de forma visible (RD-059/RD-063). No usar como resultados oficiales.') }}
            </flux:callout>
        @endif

        @php
            $usuario = auth()->user()->segUsuario;

            $tarjetas = [
                [
                    'route' => 'backoffice.actas.index',
                    'titulo' => __('Actas'),
                    'descripcion' => __('Ciclo de vida, cadena de custodia, capturas e imágenes.'),
                    'visible' => $usuario?->tienePermiso('actas.consultar') ?? false,
                ],
                [
                    'route' => 'backoffice.acopio.formulario',
                    'titulo' => __('Acopio CATD'),
                    'descripcion' => __('Recepción de actas y bitácora de acopio.'),
                    'visible' => $usuario?->tienePermiso('acopio.ejecutar') ?? false,
                ],
                [
                    'route' => 'backoffice.captura.cola',
                    'titulo' => __('Captura'),
                    'descripcion' => __('Cola de captura redundante (intentos 2 y 3 ciegos).'),
                    'visible' => ($usuario?->tienePermiso('captura.ejecutar') ?? false) && ($usuario?->tieneRol('capturista') ?? false),
                ],
                [
                    'route' => 'backoffice.validacion.cola',
                    'titulo' => __('Validación'),
                    'descripcion' => __('Discrepancias: cotejo con imagen y tipificación.'),
                    'visible' => $usuario?->tienePermiso('validacion.ejecutar') ?? false,
                ],
                [
                    'route' => 'backoffice.incidencias.index',
                    'titulo' => __('Incidencias'),
                    'descripcion' => __('Reporte y resolución de supuestos no regular.'),
                    'visible' => $usuario?->tienePermiso('actas.consultar') ?? false,
                ],
                [
                    'route' => 'backoffice.catalogos.cobertura',
                    'titulo' => __('Cobertura territorial'),
                    'descripcion' => __('Gate previo a publicación (D-09, hallazgo CHERÁN).'),
                    'visible' => true,
                ],
                [
                    'route' => 'backoffice.publicacion.index',
                    'titulo' => __('Publicación y cortes'),
                    'descripcion' => ($usuario?->tienePermiso('publicacion.ejecutar') ?? false)
                        ? __('Pipeline de publicación, paquete 18.5 con hashes y API pública.')
                        : __('Consulta de cortes publicados.'),
                    'visible' => true,
                ],
                [
                    'route' => 'backoffice.salud',
                    'titulo' => __('Salud del sistema'),
                    'descripcion' => __('Dashboard de jornada: BD, inmutabilidad, integridad de hashes y cortes.'),
                    'visible' => $usuario?->tienePermiso('operacion.monitoreo') ?? false,
                ],
            ];
        @endphp

        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            @foreach (array_filter($tarjetas, fn (array $t): bool => $t['visible']) as $tarjeta)
                <a href="{{ route($tarjeta['route']) }}" class="block transition-transform duration-150 hover:-translate-y-0.5">
                    <flux:card class="h-full">
                        <flux:heading size="lg">{{ $tarjeta['titulo'] }}</flux:heading>
                        <flux:text class="mt-1">{{ $tarjeta['descripcion'] }}</flux:text>
                    </flux:card>
                </a>
            @endforeach
        </div>

        @if ($usuario !== null)
            <flux:text class="text-xs">
                {{ __('Sesión') }}: {{ $usuario->nombre_completo }} ({{ $usuario->username }}) ·
                {{ __('roles') }}: {{ $usuario->roles->pluck('clave')->join(', ') }}
            </flux:text>
        @endif
    </div>
</x-layouts::app>
