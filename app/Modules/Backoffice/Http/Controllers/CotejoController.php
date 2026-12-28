<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Services\RegistroAuditoriaService;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cotejo manual del verificador (PTO: "Cotejo" — campo COTEJADA del acta
 * SÍ/NO). El Área de Verificación corrobora la correspondencia entre datos
 * capturados e imagen del acta.
 */
class CotejoController
{
    use AutorizaPermisos;

    public function __construct(
        private readonly RegistroAuditoriaService $auditoria,
    ) {}

    public function store(Request $request, Acta $acta): RedirectResponse
    {
        $usuario = $this->permiso('verificacion.ejecutar');

        $datos = $request->validate([
            'cotejada' => ['required', Rule::in(['SI', 'NO'])],
        ]);

        $acta->cotejada = $datos['cotejada'];
        $acta->save();

        $this->auditoria->registrar(
            accion: 'acta.cotejo',
            esquemaTabla: 'oltp_actas',
            registroId: $acta->id,
            datosDespues: ['cotejada' => $acta->cotejada],
            usuario: $usuario,
        );

        return redirect()
            ->route('backoffice.actas.detalle', $acta)
            ->with('exito', "Cotejo registrado: {$acta->cotejada}.");
    }
}
