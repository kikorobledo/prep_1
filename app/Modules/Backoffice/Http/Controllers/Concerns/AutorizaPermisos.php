<?php

namespace App\Modules\Backoffice\Http\Controllers\Concerns;

use App\Modules\Identidad\Models\Usuario;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Autorización por permiso para el backoffice (RD-005/RD-068).
 *
 * Denegación por defecto: todo endpoint exige permiso explícito y perfil
 * operativo activo. La separación de funciones se aplica por rol y permiso
 * (quien captura no valida; quien valida no publica sin autorización).
 */
trait AutorizaPermisos
{
    /**
     * Exige el permiso al perfil operativo del usuario autenticado.
     *
     * @throws HttpException 403
     */
    private function permiso(string $clave): Usuario
    {
        $usuario = auth()->user()?->segUsuario;

        abort_if($usuario === null || ! $usuario->activo, 403, 'Perfil operativo ausente o inactivo.');
        abort_unless($usuario->tienePermiso($clave), 403, "Permiso requerido: {$clave}");

        return $usuario;
    }
}
