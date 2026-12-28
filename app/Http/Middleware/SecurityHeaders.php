<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad HTTP (RD-074).
 *
 * Se aplican a todas las respuestas (portal público, backoffice y API).
 * La Content-Security-Policy completa requiere inventario de assets y
 * hashes (Vite/Flux); queda pendiente para Fase 5 junto con el DAST —
 * ver docs/DESVIACIONES_MYSQL.md y plan §6.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        return $response;
    }
}
