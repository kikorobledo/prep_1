<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Services\ConciliacionService;
use App\Modules\Publicacion\Services\PublicacionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Backoffice de publicación (Fase 3, Gate 3).
 *
 * Índice de cortes por elección, disparo manual de cortes (permiso
 * publicacion.ejecutar), descarga de archivos del paquete 18.5 y conciliación
 * interna (CP-07). La publicación es inmutable (CP-10): corregir exige un
 * nuevo corte versionado.
 */
class PublicacionController
{
    use AutorizaPermisos;

    /**
     * GET /backoffice/publicacion
     */
    public function __invoke(): View
    {
        $elecciones = Eleccion::query()->orderBy('clave')->get();

        $cortes = CortePublicacion::query()
            ->with(['eleccion', 'resumen', 'archivos'])
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (CortePublicacion $c): string => $c->eleccion->clave);

        return view('backoffice.publicacion.index', [
            'elecciones' => $elecciones,
            'cortesPorEleccion' => $cortes,
        ]);
    }

    /**
     * POST /backoffice/publicacion — genera un corte.
     */
    public function generar(Request $request, PublicacionService $publicacion): RedirectResponse
    {
        $usuario = $this->permiso('publicacion.ejecutar');

        $datos = $request->validate([
            'eleccion' => ['required', 'string', Rule::in([
                Eleccion::GUBERNATURA, Eleccion::DIPUTACIONES, Eleccion::AYUNTAMIENTOS,
            ])],
        ]);

        $eleccion = Eleccion::query()->where('clave', $datos['eleccion'])->firstOrFail();

        try {
            $corte = $publicacion->ejecutarCorte($eleccion, $usuario);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'No fue posible generar el corte: '.$e->getMessage());
        }

        return back()->with('exito', sprintf(
            'Corte #%d (%s) publicado con %s. Hash de paquete: %s',
            $corte->numero_corte,
            $corte->etiqueta,
            $corte->estado,
            substr((string) $corte->hash_paquete, 0, 16).'…',
        ));
    }

    /**
     * GET /backoffice/publicacion/archivos/{archivo} — descarga autorizada.
     */
    public function descargar(ArchivoPublicado $archivo): Response
    {
        $usuario = auth()->user()?->segUsuario;

        abort_if($usuario === null || ! $usuario->activo, 403);
        abort_unless(
            $usuario->tienePermiso('publicacion.ejecutar') || $usuario->tienePermiso('publicacion.autorizar'),
            403,
            'Permiso requerido: publicacion.ejecutar o publicacion.autorizar.',
        );

        $disk = Storage::disk((string) config('prep.publicacion.disk', 'private'));

        abort_unless($disk->exists($archivo->ruta), 404, 'Objeto no disponible en almacenamiento.');

        $contenido = $disk->get($archivo->ruta);

        abort_if($contenido === null || hash('sha256', $contenido) !== $archivo->hash_sha256, 500, 'Hash del archivo no coincide con el publicado.');

        return response($contenido, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$archivo->nombre_oficial.'"',
            'X-Archivo-Hash' => $archivo->hash_sha256,
        ]);
    }

    /**
     * GET /backoffice/publicacion/conciliar/{corte} — conciliación interna.
     */
    public function conciliar(CortePublicacion $corte, ConciliacionService $conciliacion): RedirectResponse
    {
        $this->permiso('publicacion.ejecutar');

        $resultado = $conciliacion->conciliar($corte);

        if ($resultado['concilia']) {
            return back()->with('exito', "Corte #{$corte->id}: concilia ✓ (resumen y agregados coinciden con el recálculo desde oltp).");
        }

        $resumen = collect($resultado['diferencias'])
            ->map(fn (array $d): string => "{$d['campo']}: persistido={$d['persistido']} recalculado={$d['recalculado']}")
            ->join('; ');

        return back()->with('error', "Corte #{$corte->id}: {$resumen}");
    }
}
