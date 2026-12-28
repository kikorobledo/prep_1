<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Imagenes\Services\ImagenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Imágenes de acta (Fase 2): alta segura (RD-015) y visor controlado por
 * rol (RD-075: sin exposición directa del almacenamiento).
 */
class ImagenController
{
    use AutorizaPermisos;

    public function __construct(
        private readonly ImagenService $imagenes,
    ) {}

    /**
     * Alta de imagen (digitalización en CATD/CCV o ingesta asistida).
     */
    public function store(Request $request, Acta $acta): RedirectResponse
    {
        $usuario = $this->permiso('acopio.ejecutar');

        $request->validate([
            'archivo' => ['required', 'file', 'max:'.intdiv((int) config('prep.imagenes_actas.max_bytes', 20971520), 1024)],
            'origen' => ['nullable', 'in:CATD,Casilla,PREP_Casilla'],
            'calidad' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $imagen = $this->imagenes->registrar(
            acta: $acta,
            archivo: $request->file('archivo'),
            origen: (string) $request->input('origen', 'CATD'),
            calidad: $request->filled('calidad') ? (int) $request->input('calidad') : null,
            actor: $usuario,
        );

        return redirect()
            ->route('backoffice.actas.detalle', $acta)
            ->with('exito', "Imagen v{$imagen->version} registrada (SHA-256: ".substr($imagen->hash_sha256, 0, 16).'…).');
    }

    /**
     * Visor: sirve el objeto privado solo con autorización (RD-075).
     */
    public function show(Acta $acta, ActaImagen $imagen): BinaryFileResponse|Response
    {
        $this->permiso('actas.consultar');

        abort_unless($imagen->acta_id === $acta->id, 404);

        // Integridad verificable en cada visualización (RD-070).
        abort_unless($this->imagenes->verificar($imagen), 500, 'Hash SHA-256 no verifica: imagen comprometida.');

        return response()->file($this->imagenes->rutaAbsoluta($imagen), [
            'Content-Type' => $imagen->mime,
            'Content-Disposition' => 'inline; filename="'.$imagen->hash_sha256.'.img"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
