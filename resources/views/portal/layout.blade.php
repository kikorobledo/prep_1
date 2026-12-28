<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="Portal público de resultados preliminares del PREP — Michoacán 2026–2027.@if(config('prep.simulado')) Datos de prueba simulados.@endif" />
    <title>@yield('title', 'Portal público') · PREP Michoacán 2027</title>

    <script>
        // Modo claro/oscuro: preferencia guardada o del sistema (sin FOUC).
        (() => {
            const guardado = localStorage.getItem('prep-theme');
            const oscuro = guardado ? guardado === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', oscuro);
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-neutral-50 text-neutral-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
    <a href="#contenido"
       class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-neutral-900 focus:px-4 focus:py-2 focus:text-white dark:focus:bg-white dark:focus:text-neutral-900">
        Saltar al contenido
    </a>

    @if (config('prep.simulado'))
        <div role="note" class="bg-amber-400 px-4 py-2 text-center text-sm font-semibold text-amber-950">
            [SIMULADO] Ambiente de desarrollo/QA con datos sintéticos (RD-059/RD-063).
            Nada de esto son resultados oficiales.
        </div>
    @endif

    <header class="border-b border-neutral-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3">
            <a href="{{ route('portal.inicio') }}" class="flex items-center gap-2 font-semibold">
                <span aria-hidden="true" class="inline-block h-8 w-8 rounded bg-blue-700 text-center leading-8 text-white">i</span>
                <span>PREP Michoacán <span class="text-neutral-500 dark:text-zinc-400">2026–2027</span></span>
            </a>

            <nav aria-label="Principal" class="flex flex-wrap items-center gap-4 text-sm">
                <a href="{{ route('portal.inicio') }}" @class(['font-semibold text-blue-700 dark:text-blue-300' => request()->routeIs('portal.inicio'), 'text-neutral-600 hover:text-neutral-900 dark:text-zinc-400 dark:hover:text-white' => ! request()->routeIs('portal.inicio')])>Inicio</a>
                <a href="{{ route('portal.guia') }}" @class(['font-semibold text-blue-700 dark:text-blue-300' => request()->routeIs('portal.guia'), 'text-neutral-600 hover:text-neutral-900 dark:text-zinc-400 dark:hover:text-white' => ! request()->routeIs('portal.guia')])>Guía y descargas</a>
            </nav>

            <button type="button" id="prep-theme-toggle" aria-label="Cambiar modo claro/oscuro"
                    class="ml-auto rounded-lg border border-neutral-300 px-3 py-1.5 text-sm hover:bg-neutral-100 dark:border-zinc-600 dark:hover:bg-zinc-700">
                <span aria-hidden="true">◐</span> Tema
            </button>
        </div>
    </header>

    <main id="contenido" class="mx-auto max-w-6xl px-4 py-8">
        @yield('content')
    </main>

    <footer class="mt-12 border-t border-neutral-200 py-6 text-sm text-neutral-500 dark:border-zinc-700 dark:text-zinc-400">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4">
            <p>Instituto Electoral de Michoacán · COTAPREP 2026–2027 · Programa de Resultados Electorales Preliminares.</p>
            <p>
                Datos publicados bajo cortes inmutables con hash SHA-256 ·
                <a href="/api/v1/elecciones" class="underline hover:text-neutral-800 dark:hover:text-zinc-200">API pública v1</a>
            </p>
        </div>
    </footer>

    <script>
        document.getElementById('prep-theme-toggle')?.addEventListener('click', () => {
            const oscuro = document.documentElement.classList.toggle('dark');
            localStorage.setItem('prep-theme', oscuro ? 'dark' : 'light');
        });
    </script>
</body>
</html>