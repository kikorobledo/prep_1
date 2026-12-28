<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Captura\Models\Captura;
use App\Modules\Captura\Models\Comparacion;
use App\Modules\Captura\Services\ComparacionService;
use App\Modules\Identidad\Models\Usuario;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Validacion\Exceptions\ValidacionNoPermitidaException;
use App\Modules\Validacion\Services\ContabilizacionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Validación de discrepancias (Fase 2): cola, cotejo contra imagen y
 * resolución con autorización excepcional cuando aplica (plan §2.1, CP-08).
 */
class ValidacionController
{
    use AutorizaPermisos;

    public function __construct(
        private readonly ContabilizacionService $contabilizacion,
        private readonly ComparacionService $comparacion,
    ) {}

    public function cola(): View
    {
        $this->permiso('validacion.ejecutar');

        return view('backoffice.validacion.cola', [
            'actas' => Acta::query()
                ->where('estado', Acta::ESTADO_EN_VALIDACION)
                ->with(['eleccion', 'casilla'])
                ->orderBy('id')
                ->get(),
        ]);
    }

    /**
     * Detalle de cotejo: datos de la última captura vs imagen del acta.
     */
    public function detalle(Acta $acta): View
    {
        $this->permiso('validacion.ejecutar');

        $capturas = Captura::query()
            ->where('acta_id', $acta->id)
            ->with('usuario')
            ->orderBy('intento')
            ->get();

        return view('backoffice.validacion.detalle', [
            'acta' => $acta->load(['eleccion', 'casilla']),
            'capturas' => $capturas,
            'comparaciones' => Comparacion::query()->where('acta_id', $acta->id)->orderBy('id')->get(),
            'imagen' => ActaImagen::query()
                ->where('acta_id', $acta->id)
                ->where('es_principal', true)
                ->first(),
            'tipificaciones' => ContabilizacionService::TIPIFICACIONES,
            'puedeAutorizar' => auth()->user()->segUsuario?->tienePermiso('validacion.autorizar') ?? false,
            'coordinadores' => Usuario::query()
                ->whereHas('roles', fn ($q) => $q->where('clave', 'coordinacion_validacion'))
                ->where('activo', true)
                ->get(),
            'totales' => $capturas->mapWithKeys(fn (Captura $c): array => [
                $c->intento => $this->comparacion->totalCalculado($c),
            ]),
        ]);
    }

    public function resolver(Request $request, Acta $acta): RedirectResponse
    {
        $validador = $this->permiso('validacion.ejecutar');

        $datos = $request->validate([
            'tipificacion' => ['required', Rule::in(ContabilizacionService::TIPIFICACIONES)],
            'decision' => ['required', Rule::in(ContabilizacionService::DECISIONES)],
            'resolucion' => ['nullable', 'string', 'max:2000'],
            'coordinador_id' => ['nullable', 'exists:seg_usuarios,id'],
        ]);

        $coordinador = isset($datos['coordinador_id'])
            ? Usuario::query()->whereKey($datos['coordinador_id'])->firstOrFail()
            : null;

        try {
            $this->contabilizacion->resolver(
                acta: $acta,
                validador: $validador,
                tipificacion: (string) $datos['tipificacion'],
                decision: (string) $datos['decision'],
                resolucion: $datos['resolucion'] ?? null,
                coordinador: $coordinador,
            );
        } catch (ValidacionNoPermitidaException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()
            ->route('backoffice.validacion.cola')
            ->with('exito', "Acta {$acta->clave_acta} resuelta en validación.");
    }
}
