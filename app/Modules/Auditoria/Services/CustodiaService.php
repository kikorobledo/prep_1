<?php

namespace App\Modules\Auditoria\Services;

use App\Modules\Auditoria\Models\EventoTrazabilidad;
use App\Modules\Identidad\Models\Usuario;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Cadena de custodia electoral (plan §7, RD-006/RD-071).
 *
 * Registro append-only de origen, recepción, transformación, publicación y
 * empaquetado de cada acta. Opcionalmente encadena hashes (hash del evento
 * anterior + payload) para custodia reforzada (DB-05).
 */
class CustodiaService
{
    /**
     * Registra un evento de custodia para un acta.
     *
     * @param  array<string, mixed>  $detalle
     */
    public function registrar(
        string $evento,
        ?int $actaId = null,
        ?int $imagenId = null,
        ?Usuario $actor = null,
        array $detalle = [],
        ?CarbonInterface $fechaHora = null,
    ): EventoTrazabilidad {
        $eventoModelo = new EventoTrazabilidad([
            'acta_id' => $actaId,
            'imagen_id' => $imagenId,
            'evento' => $evento,
            'actor_tipo' => $actor instanceof Usuario ? 'usuario' : 'sistema',
            'actor_id' => $actor?->id,
            'fecha_hora' => $fechaHora ?? now(),
            'detalle' => $detalle,
        ]);

        $eventoModelo->hash_evento = $this->calcularHashEncadenado($eventoModelo);
        $eventoModelo->save();

        return $eventoModelo;
    }

    /**
     * Hash encadenado: SHA-256 del evento anterior + payload del evento.
     * Si no hay evento previo para el acta, se hashea solo el payload.
     *
     * @return string SHA-256 en hex minúsculas (64 caracteres).
     */
    private function calcularHashEncadenado(EventoTrazabilidad $evento): string
    {
        $previo = EventoTrazabilidad::query()
            ->where('acta_id', $evento->acta_id)
            ->orderByDesc('id')
            ->value('hash_evento');

        $payload = json_encode([
            'acta_id' => $evento->acta_id,
            'evento' => $evento->evento,
            'actor_tipo' => $evento->actor_tipo,
            'actor_id' => $evento->actor_id,
            'fecha_hora' => $evento->fecha_hora->toIso8601String(),
            'detalle' => $evento->detalle,
        ], JSON_THROW_ON_ERROR);

        return hash('sha256', ($previo ?? '').'|'.$payload);
    }

    /**
     * Verifica la integridad de la cadena de custodia de un acta.
     *
     * @return array{valida: bool, roto_en: int|null} id del primer evento inconsistente.
     */
    public function verificarCadena(int $actaId): array
    {
        $eventos = EventoTrazabilidad::query()
            ->where('acta_id', $actaId)
            ->orderBy('id')
            ->get();

        $previo = null;

        foreach ($eventos as $evento) {
            $payload = json_encode([
                'acta_id' => $evento->acta_id,
                'evento' => $evento->evento,
                'actor_tipo' => $evento->actor_tipo,
                'actor_id' => $evento->actor_id,
                'fecha_hora' => $evento->fecha_hora->toIso8601String(),
                'detalle' => $evento->detalle,
            ], JSON_THROW_ON_ERROR);

            $esperado = hash('sha256', ($previo ?? '').'|'.$payload);

            if (! hash_equals($esperado, (string) $evento->hash_evento)) {
                return ['valida' => false, 'roto_en' => $evento->id];
            }

            $previo = $evento->hash_evento;
        }

        return ['valida' => true, 'roto_en' => null];
    }

    /** Genera un identificador de correlación para logs estructurados (RD-079). */
    public function correlacion(): string
    {
        return (string) Str::uuid();
    }
}
