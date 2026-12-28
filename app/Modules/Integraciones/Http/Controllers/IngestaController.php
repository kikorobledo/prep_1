<?php

namespace App\Modules\Integraciones\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Services\RegistroAuditoriaService;
use App\Modules\Imagenes\Exceptions\ImagenNoValidaException;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Imagenes\Services\ImagenService;
use App\Modules\Integraciones\Http\Requests\IngestaImagenRequest;
use Illuminate\Http\JsonResponse;

/**
 * Ingesta segura de imágenes de acta (Fase 5, §4.9 — Gate 5).
 *
 * Orígenes: PREP Casilla (app INE), CRID y equipos de digitalización CATD.
 * Controles (RD-011/056/065/073, A10):
 *  - autenticación de servicio: token Sanctum con ability `ingesta` y
 *    expiración (RD-056; cuentas y expiración gestionadas por Informática);
 *  - validación en servidor con esquema explícito (IngestaImagenRequest);
 *  - allowlist de orígenes (config prep.ingesta);
 *  - integridad: el servidor recalcula el SHA-256 y el MIME real (finfo) —
 *    la imagen se rechaza si el hash declarado no verifica;
 *  - idempotencia: reenvío del mismo contenido (acta, hash) no duplica —
 *    devuelve la versión existente (200 `duplicado_ignorado`);
 *  - rate limiting por token (throttle:ingesta, RD-073).
 *
 * Las llamadas SALIENTES hacia CRID/PREP Casilla no se implementan hasta
 * ratificar las RoE de integración (A10/SSRF: solo endpoints con allowlist).
 */
class IngestaController
{
    public const ABILITY = 'ingesta';

    public function __construct(
        private readonly ImagenService $imagenes,
        private readonly RegistroAuditoriaService $auditoria,
    ) {}

    /**
     * POST /api/ingesta/imagenes
     */
    public function imagenes(IngestaImagenRequest $request): JsonResponse
    {
        // Ability mínima del token de servicio (RD-056).
        abort_unless($request->user()?->tokenCan(self::ABILITY), 403, 'Token sin ability '.self::ABILITY.'.');

        $acta = Acta::query()->where('clave_acta', $request->string('clave_acta'))->firstOrFail();

        $contenido = $request->contenido();
        $hash = hash('sha256', $contenido);

        // Integridad: hash declarado vs recalculado (rechazo sin registrar).
        if (! hash_equals((string) $request->string('hash_sha256'), $hash)) {
            return response()->json([
                'error' => 'hash_no_verifica',
                'mensaje' => 'El hash declarado no corresponde al contenido recibido.',
            ], 422);
        }

        // Idempotencia: mismo contenido ya registrado para el acta.
        $existente = ActaImagen::query()
            ->where('acta_id', $acta->id)
            ->where('hash_sha256', $hash)
            ->first();

        if ($existente !== null) {
            return response()->json([
                'id' => $existente->id,
                'version' => $existente->version,
                'hash_sha256' => $existente->hash_sha256,
                'estado' => 'duplicado_ignorado',
            ]);
        }

        // Versión explícita ya existente: idempotente también.
        $version = $request->integer('version') ?: null;

        if ($version !== null && ActaImagen::query()->where('acta_id', $acta->id)->where('version', $version)->exists()) {
            $imagen = ActaImagen::query()->where('acta_id', $acta->id)->where('version', $version)->firstOrFail();

            return response()->json([
                'id' => $imagen->id,
                'version' => $imagen->version,
                'hash_sha256' => $imagen->hash_sha256,
                'estado' => 'duplicado_ignorado',
            ]);
        }

        try {
            $imagen = $this->imagenes->registrarContenido(
                acta: $acta,
                contenido: $contenido,
                origen: (string) $request->string('origen'),
                calidad: $request->integer('calidad') ?: null,
                actor: null, // servicio automatizado: custodia con actor 'sistema'
            );
        } catch (ImagenNoValidaException $e) {
            // MIME real/tamaño inválidos verificados por el servidor (RD-011/015).
            return response()->json([
                'error' => 'imagen_no_valida',
                'mensaje' => $e->getMessage(),
            ], 422);
        }

        $this->auditoria->registrar(
            accion: 'ingesta.imagen',
            esquemaTabla: 'oltp_actas_imagenes',
            registroId: $imagen->id,
            datosDespues: [
                'clave_acta' => $acta->clave_acta,
                'origen' => $imagen->origen,
                'version' => $imagen->version,
                'hash_sha256' => $imagen->hash_sha256,
                'token_id' => $request->user()->id,
            ],
        );

        return response()->json([
            'id' => $imagen->id,
            'version' => $imagen->version,
            'hash_sha256' => $imagen->hash_sha256,
            'estado' => 'registrada',
        ], 201);
    }
}
