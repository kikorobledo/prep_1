<?php

namespace App\Modules\Identidad\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exigencia de MFA para roles críticos (RD-054, RD-067, plan §7).
 *
 * Captura, verificación, validación, publicación y administración requieren
 * segundo factor confirmado. Los roles críticos se definen por la clave del
 * rol (seg_roles); la política completa (TOTP/passkey) la gestiona Fortify.
 *
 * además bloquea el acceso a perfiles inactivos (baja de personal, RD-057).
 */
class EnsureMfa
{
    /** Roles que exigen MFA confirmado (separación de funciones, RD-005). */
    private const ROLES_CRITICOS = [
        'admin_sistema',
        'coordinacion_operacion',
        'coordinacion_validacion',
        'capturista',
        'verificador',
        'validador',
        'devops_sre',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $segUsuario = $user->segUsuario;

        if ($segUsuario !== null && ! $segUsuario->activo) {
            abort(403, 'Usuario inactivo: contacte a la Coordinación de Informática.');
        }

        $rolesCriticos = $segUsuario !== null
            && $segUsuario->roles->pluck('clave')->intersect(self::ROLES_CRITICOS)->isNotEmpty();

        if ($rolesCriticos && $user->two_factor_confirmed_at === null && Route::has('two-factor.login')) {
            return redirect()->route('two-factor.login')
                ->with('error', 'Su perfil requiere autenticación de dos factores antes de continuar.');
        }

        return $next($request);
    }
}
