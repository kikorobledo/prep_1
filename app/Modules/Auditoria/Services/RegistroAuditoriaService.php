<?php

namespace App\Modules\Auditoria\Services;

use App\Models\User;
use App\Modules\Auditoria\Models\Auditoria;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Registro de auditoría de sistema (seg_auditoria, RD-006/RD-071).
 *
 * Append-only: cada acción sensible (login, logout, cambio de estado,
 * exportación, administración) se registra con quién/qué/cuándo/desde dónde.
 */
class RegistroAuditoriaService
{
    public function __construct(
        private readonly Request $request,
    ) {}

    /**
     * @param  array<string, mixed>|null  $datosAntes
     * @param  array<string, mixed>|null  $datosDespues
     */
    public function registrar(
        string $accion,
        ?string $esquemaTabla = null,
        ?int $registroId = null,
        ?array $datosAntes = null,
        ?array $datosDespues = null,
        ?Usuario $usuario = null,
    ): Auditoria {
        $autenticado = auth()->user();
        $usuario ??= $autenticado instanceof User ? $autenticado->segUsuario : null;

        return Auditoria::query()->create([
            'usuario_id' => $usuario?->id,
            'accion' => $accion,
            'esquema_tabla' => $esquemaTabla,
            'registro_id' => $registroId,
            'datos_antes' => $datosAntes,
            'datos_despues' => $datosDespues,
            'ip' => $this->request->ip(),
            'fecha_hora' => now(),
        ]);
    }
}
