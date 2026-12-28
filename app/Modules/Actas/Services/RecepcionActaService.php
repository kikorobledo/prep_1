<?php

namespace App\Modules\Actas\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Services\CustodiaService;
use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Identidad\Models\Usuario;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Recepción y acopio de actas en CATD (PTO: "Acopio" + Bitácora de Acopio).
 *
 * Dos vías de registro:
 *  1. Acta EN CATÁLOGO: a partir de cat_actas_esperadas (casilla × elección ×
 *     MR/RP). El acta nace en estado `acopiada` con su fecha/hora de recepción.
 *  2. Acta FUERA DE CATÁLOGO (D-03/CP-08): unidad no incluida en el catálogo
 *     oficial; se registra con `ubicacion_descriptiva` y estado
 *     `fuera_catalogo`, con tratamiento separado en publicación.
 *
 * Cada recepción emite evento de custodia (`acopio`) — sustituye la bitácora
 * física de acopio (glosario: se materializa en oltp_eventos_trazabilidad).
 */
class RecepcionActaService
{
    public function __construct(
        private readonly CustodiaService $custodia,
    ) {}

    /**
     * Registra la recepción de un acta del catálogo en CATD.
     *
     * @throws ValidationException si la acta esperada ya fue recibida.
     */
    public function recibirEsperada(ActaEsperada $actaEsperada, ?CarbonInterface $fechaAcopio = null, ?Usuario $actor = null): Acta
    {
        $casilla = $actaEsperada->casilla;
        $eleccion = $actaEsperada->eleccion;
        $fecha = $fechaAcopio ?? now();

        $yaExiste = Acta::query()
            ->where('acta_esperada_id', $actaEsperada->id)
            ->exists();

        if ($yaExiste) {
            throw ValidationException::withMessages([
                'acta_esperada_id' => 'El acta esperada ya fue recibida en un CATD.',
            ]);
        }

        $acta = Acta::query()->create([
            'election_id' => $eleccion->id,
            'acta_esperada_id' => $actaEsperada->id,
            'casilla_id' => $casilla->id,
            'tipo_acta' => $actaEsperada->tipo_acta,
            'clave_acta' => $this->generarClaveActa($eleccion->clave, $actaEsperada->tipo_acta, $casilla->clave_casilla),
            'estado' => Acta::ESTADO_ACOPIADA,
            'origen' => 'CATD',
            'fecha_acopio' => $fecha,
        ]);

        // Bitácora de acopio: fecha y hora (formato 24 h) de recepción en CATD.
        $this->custodia->registrar(
            evento: 'acopio',
            actaId: $acta->id,
            actor: $actor,
            detalle: [
                'catd' => config('prep.catd_sede', 'sintetico'),
                'bitacora' => $fecha->toIso8601String(),
                'clave_casilla' => $casilla->clave_casilla,
            ],
            fechaHora: $fecha,
        );

        return $acta;
    }

    /**
     * Registra un acta FUERA DE CATÁLOGO (unidad no esperada).
     *
     * @param  string  $ubicacionDescriptiva  ubicación capturada manualmente.
     */
    public function recibirFueraDeCatalogo(
        int $electionId,
        string $tipoActa,
        string $ubicacionDescriptiva,
        ?CarbonInterface $fechaAcopio = null,
        ?Usuario $actor = null,
        ?string $observaciones = null,
    ): Acta {
        $fecha = $fechaAcopio ?? now();

        $acta = Acta::query()->create([
            'election_id' => $electionId,
            'acta_esperada_id' => null,
            'casilla_id' => null,
            'ubicacion_descriptiva' => [
                'descripcion' => $ubicacionDescriptiva,
                'registrada_manualmente' => true,
            ],
            'tipo_acta' => $tipoActa,
            'clave_acta' => $this->generarClaveActa(
                (string) Eleccion::query()->whereKey($electionId)->value('clave'),
                $tipoActa,
                'FUERA-'.substr(hash('sha256', $ubicacionDescriptiva.$fecha->toIso8601String()), 0, 12),
            ),
            'estado' => Acta::ESTADO_FUERA_CATALOGO,
            'origen' => 'CATD',
            'fecha_acopio' => $fecha,
            'observaciones' => $observaciones,
        ]);

        $this->custodia->registrar(
            evento: 'acopio',
            actaId: $acta->id,
            actor: $actor,
            detalle: [
                'fuera_catalogo' => true,
                'bitacora' => $fecha->toIso8601String(),
            ],
            fechaHora: $fecha,
        );

        return $acta;
    }

    /**
     * CLAVE_ACTA (LEEME): elección + tipo de acta + unidad.
     */
    private function generarClaveActa(string $eleccion, string $tipoActa, string $unidad): string
    {
        $clave = sprintf('%s-%s-%s', $eleccion, $tipoActa, $unidad);

        // UNIQUE en oltp_actas.clave_acta: colisión => sufijo determinista.
        $sufijo = 1;

        while (Acta::query()->where('clave_acta', $clave)->exists()) {
            $clave = sprintf('%s-%s-%s#%d', $eleccion, $tipoActa, $unidad, ++$sufijo);
        }

        return $clave;
    }
}
