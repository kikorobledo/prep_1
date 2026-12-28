<?php

use App\Http\Middleware\SecurityHeaders;
use App\Modules\Identidad\Middleware\EnsureMfa;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withCommands(array_merge(
        [app_path('Console/Commands')],
        // Comandos Artisan por módulo (app/Modules/<Dominio>/Console/Commands).
        glob(app_path('Modules/*/Console/Commands')) ?: [],
    ))
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            // Exigencia de MFA para roles críticos (RD-054/RD-067).
            'mfa' => EnsureMfa::class,
        ]);

        // Cabeceras de seguridad en todas las respuestas (RD-074).
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
