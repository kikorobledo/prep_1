<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Models\EventoTrazabilidad;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Captura\Models\Captura;
use App\Modules\Captura\Models\Comparacion;
use App\Modules\Imagenes\Models\ActaImagen;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Detalle de acta: identificación, ciclo de vida, cadena de custodia,
 * imágenes, capturas (con máscara de datos según rol), comparaciones e
 * incidencias.
 *
 * Ceguedad (PTO): el contenido de votos de las capturas solo se muestra a
 * roles de verificación/validación/auditoría/administración; los capturistas
 * únicamente ven el resumen de sus envíos (nunca datos ajenos).
 */
class ActaDetalleController
{
    use AutorizaPermisos;

    private const ROLES_CON_DATOS_CAPTURA = [
        'verificacion.ejecutar',
        'validacion.ejecutar',
        'validacion.autorizar',
        'auditoria.consultar',
        'administracion.gestionar',
        'publicacion.autorizar',
    ];

    public function __invoke(Request $request, Acta $acta): View
    {
        $this->permiso('actas.consultar');

        $usuario = auth()->user()->segUsuario;

        $veDatosCaptura = collect(self::ROLES_CON_DATOS_CAPTURA)
            ->contains(fn (string $permiso): bool => $usuario->tienePermiso($permiso));

        $capturas = Captura::query()
            ->where('acta_id', $acta->id)
            ->with('usuario.roles')
            ->orderBy('intento')
            ->get()
            ->map(function (Captura $captura) use ($veDatosCaptura): Captura {
                if (! $veDatosCaptura) {
                    // Máscara: el capturista no ve datos de votos (ceguedad).
                    $captura->setAttribute('datos', null);
                }

                return $captura;
            });

        return view('backoffice.actas.detalle', [
            'acta' => $acta->load(['eleccion', 'casilla.municipio', 'casilla.distrito', 'actaEsperada']),
            'eventos' => EventoTrazabilidad::query()
                ->where('acta_id', $acta->id)
                ->orderBy('id')
                ->get(),
            'imagenes' => ActaImagen::query()->where('acta_id', $acta->id)->orderBy('version')->get(),
            'capturas' => $capturas,
            'veDatosCaptura' => $veDatosCaptura,
            'comparaciones' => Comparacion::query()
                ->where('acta_id', $acta->id)
                ->orderBy('id')
                ->get(),
            'incidencias' => $acta->incidencias()->with(['reportadoPor', 'resueltaPor'])->orderByDesc('id')->get(),
        ]);
    }
}
