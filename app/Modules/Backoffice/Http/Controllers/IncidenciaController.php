<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Incidencia;
use App\Modules\Auditoria\Services\RegistroAuditoriaService;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Incidencias operativas (plan §2.2, Anexo 13 RE num. 31): reporte y
 * resolución con trazabilidad de responsable.
 */
class IncidenciaController
{
    use AutorizaPermisos;

    public function __construct(
        private readonly RegistroAuditoriaService $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->permiso('actas.consultar');

        return view('backoffice.incidencias.index', [
            'incidencias' => Incidencia::query()
                ->with(['acta', 'reportadoPor', 'resueltaPor'])
                ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->input('estado')))
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString(),
            'tipos' => Incidencia::TIPOS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $usuario = $this->permiso('actas.consultar');

        $datos = $request->validate([
            'acta_id' => ['nullable', 'exists:oltp_actas,id'],
            'tipo' => ['required', Rule::in(Incidencia::TIPOS)],
            'descripcion' => ['required', 'string', 'max:2000'],
        ]);

        $incidencia = Incidencia::query()->create([
            'acta_id' => $datos['acta_id'] ?? null,
            'tipo' => $datos['tipo'],
            'descripcion' => $datos['descripcion'],
            'estado' => Incidencia::ESTADO_ABIERTA,
            'reportado_por' => $usuario->id,
            'fecha_reporte' => now(),
        ]);

        $this->auditoria->registrar(
            accion: 'incidencia.reporte',
            esquemaTabla: 'oltp_incidencias',
            registroId: $incidencia->id,
            datosDespues: ['tipo' => $incidencia->tipo],
            usuario: $usuario,
        );

        return redirect()
            ->route('backoffice.incidencias.index')
            ->with('exito', 'Incidencia reportada.');
    }

    public function resolver(Request $request, Incidencia $incidencia): RedirectResponse
    {
        $usuario = $this->permiso('acopio.ejecutar');

        abort_unless($incidencia->estado !== Incidencia::ESTADO_RESUELTA, 422, 'La incidencia ya está resuelta.');

        $incidencia->update([
            'estado' => Incidencia::ESTADO_RESUELTA,
            'resuelta_por' => $usuario->id,
            'fecha_resolucion' => now(),
        ]);

        $this->auditoria->registrar(
            accion: 'incidencia.resolucion',
            esquemaTabla: 'oltp_incidencias',
            registroId: $incidencia->id,
            usuario: $usuario,
        );

        return redirect()
            ->route('backoffice.incidencias.index')
            ->with('exito', 'Incidencia resuelta.');
    }
}
