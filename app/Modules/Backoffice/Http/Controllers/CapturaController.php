<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Auditoria\Services\CustodiaService;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Captura\Exceptions\CapturaNoPermitidaException;
use App\Modules\Captura\Models\Captura;
use App\Modules\Captura\Services\AsignacionService;
use App\Modules\Captura\Services\ComparacionService;
use App\Modules\Catalogos\Models\OpcionVoto;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Captura redundante (PTO, CP-09) — cola, formulario ciego y envío.
 *
 * Ceguedad garantizada en servidor: el formulario NUNCA carga capturas
 * previas (intentos 2 y 3); el servicio fuerza `ciega` y el trigger de BD
 * `oltp_capturas_reglas_*` es la última línea.
 *
 * Contrato de datos: { votos: {opcion_id: int}, no_registradas: int, nulos: int }.
 */
class CapturaController
{
    use AutorizaPermisos;

    public function __construct(
        private readonly AsignacionService $asignacion,
        private readonly ComparacionService $comparacion,
        private readonly ActaStateMachine $machine,
        private readonly CustodiaService $custodia,
    ) {}

    /**
     * Cola de actas capturables por el usuario (asignación por elegibilidad).
     */
    public function cola(Request $request): View
    {
        $usuario = $this->permiso('captura.ejecutar');

        abort_unless($usuario->tieneRol('capturista'), 403, 'Se requiere el rol capturista.');

        $actas = $this->asignacion->colaPendiente($usuario);

        $intentos = [];

        foreach ($actas as $acta) {
            try {
                $intentos[$acta->id] = $this->asignacion->proximoIntento($acta);
            } catch (CapturaNoPermitidaException) {
                continue; // el acta ya no es capturable por este usuario
            }
        }

        return view('backoffice.captura.cola', [
            'actas' => $actas->filter(fn (Acta $a): bool => isset($intentos[$a->id]))->values(),
            'intentos' => $intentos,
        ]);
    }

    /**
     * Formulario de captura (ciego en intentos 2 y 3: sin datos previos).
     */
    public function formulario(Acta $acta): View|RedirectResponse
    {
        $usuario = $this->permiso('captura.ejecutar');

        try {
            $intento = $this->asignacion->validarElegibilidad($acta, $usuario);
        } catch (CapturaNoPermitidaException $e) {
            return redirect()
                ->route('backoffice.captura.cola')
                ->with('error', $e->getMessage());
        }

        return view('backoffice.captura.formulario', [
            'acta' => $acta->load(['eleccion', 'casilla']),
            'intento' => $intento,
            'ciega' => $this->asignacion->esCiega($intento),
            'opciones' => OpcionVoto::query()
                ->where('election_id', $acta->election_id)
                ->orderBy('id')
                ->get(),
        ]);
    }

    /**
     * Registra la captura, transiciona el estado y ejecuta la comparación
     * automática (1v2; si discrepa y hay 3er intento, 2v3).
     */
    public function guardar(Request $request, Acta $acta): RedirectResponse
    {
        $usuario = $this->permiso('captura.ejecutar');

        $datos = $request->validate([
            'votos' => ['required', 'array'],
            'votos.*' => ['integer', 'min:0', 'max:1000000'],
            'no_registradas' => ['required', 'integer', 'min:0'],
            'nulos' => ['required', 'integer', 'min:0'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        // RD-011: las opciones deben existir en el catálogo de la elección.
        $opcionesValidas = OpcionVoto::query()
            ->where('election_id', $acta->election_id)
            ->pluck('id')
            ->flip();

        foreach (array_keys((array) $datos['votos']) as $opcionId) {
            abort_unless(
                $opcionesValidas->has((string) $opcionId) || $opcionesValidas->has($opcionId),
                422,
                "La opción {$opcionId} no pertenece al catálogo de la elección {$acta->election_id}.",
            );
        }

        try {
            $intento = $this->asignacion->validarElegibilidad($acta, $usuario);
        } catch (CapturaNoPermitidaException $e) {
            return redirect()
                ->route('backoffice.captura.cola')
                ->with('error', $e->getMessage());
        }

        $captura = DB::transaction(function () use ($acta, $usuario, $datos, $intento): Captura {
            $registro = Captura::query()->create([
                'acta_id' => $acta->id,
                'usuario_id' => $usuario->id,
                'intento' => $intento,
                'ciega' => $this->asignacion->esCiega($intento),
                'datos' => [
                    'votos' => array_map('intval', (array) $datos['votos']),
                    'no_registradas' => (int) $datos['no_registradas'],
                    'nulos' => (int) $datos['nulos'],
                ],
                'observaciones' => $datos['observaciones'] ?? null,
                'estado' => 'enviada',
                'fecha_hora' => now(),
            ]);

            $this->custodia->registrar(
                evento: "captura_{$intento}",
                actaId: $acta->id,
                actor: $usuario,
                detalle: [
                    'captura_id' => $registro->id,
                    'ciega' => $registro->ciega,
                    'total_calculado' => $this->comparacion->totalCalculado($registro),
                ],
            );

            // Estado: digitalizada → capturada_1 → capturada_2 → capturada_3.
            $this->machine->transicionar($acta, 'capturada_'.$intento, $usuario, [
                'motivo' => "captura_{$intento}_registrada",
                'captura_id' => $registro->id,
            ]);

            return $registro;
        });

        // Comparación automática: solo procede con 2 o más capturas
        // (1ª vs 2ª; si discrepa y hay 3er intento, 2ª vs 3ª).
        $totalCapturas = Captura::query()->where('acta_id', $acta->id)->count();

        $resultado = $totalCapturas >= 2
            ? $this->comparacion->comparar($acta, $usuario)
            : null;

        $mensaje = match (true) {
            $resultado === null => sprintf(
                'Captura %d registrada; la comparación automática procede al registrarse la segunda captura (ciega).',
                $intento,
            ),
            $resultado['resultado'] === ComparacionService::RESULTADO_CONCLUIDA => 'Capturas coincidentes: acta verificada y contabilizada automáticamente.',
            $resultado['resultado'] === ComparacionService::RESULTADO_REQUIERE_TERERA => 'Discrepancia entre capturas: procede la tercera captura (ciega).',
            default => 'Discrepancia persistente: el acta pasa a Validación.',
        };

        return redirect()
            ->route('backoffice.actas.detalle', $acta)
            ->with('exito', $mensaje);
    }
}
