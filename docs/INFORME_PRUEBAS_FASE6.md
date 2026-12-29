# Informe de pruebas y endurecimiento — Fase 6 (Gate 6)

**Fecha:** 2026-12-29 · **Rama:** `main` · **Suite:** 181 pruebas / 639 aserciones
(verdes) · **Pint** ✓ · **PHPStan nivel 7** 0 errores ✓

Cobertura del criterio de aceptación §4.10/§4.11 (Modulos_Laravel):
*"el simulacro reproduce cortes y concilia contra CSV de referencia; los datos
de prueba están claramente marcados"* y *"dashboard de jornada funcional;
alerta probada; restauración de respaldo verificada (procedimiento)"*.

---

## 1. Simulación (módulo `app/Modules/Simulacion`)

Los paquetes del prototipo (`PREP/*.zip`) no están en el repo, así que el
simulacro es **autónomo y determinista**:

| Pieza | Comportamiento | Prueba |
|---|---|---|
| `simulacion:generar` | municipios/casillas/actas esperadas/opciones/actas oltp sintéticos; votos por fórmula (sin azar, RD-003); composición CP-08 (cada 10 → excede lista nominal; cada 12 → fuera de catálogo); idempotente por claves `SIM-*` | `SimulacionTest::test_genera_datos_sinteticos_deterministas_e_idempotentes` |
| `simulacion:generarReferencia` | ZIP `ACTAS.csv` + `LEEME.txt` con totales por acta (estructura 18.5 provisional, ABIERTO-06) | `test_paquete_referencia_contiene_actas_y_leeme_marcados` |
| `simulacion:corte` | corte de publicación real (Pipeline Fase 3) + conciliación interna | `test_comandos_del_ciclo_de_simulacro` |
| `simulacion:conciliar` | **conciliación externa CP-07**: resumen (`actas_contabilizadas`, `total_votos_c_cs`) y filas de control de agregados contra el CSV de referencia | `test_simulacro_completo_genera_corte_y_concilia_contra_referencia` |
| `simulacion:cargar` | carga de paquetes propios (ZIP/CSV): opciones desde `CANDIDATURAS.csv`, casillas resueltas contra catálogo (sin casilla ⇒ fuera de catálogo, D-03/CP-08), idempotente por `clave_acta` | `test_cargar_paquete_es_idempotente_por_clave_acta` |

**Marcado de datos de prueba (RD-059/RD-063):** nombres `[SIMULADO]` en
opciones/municipios, `observaciones` de actas/capturas, `LEEME.txt` del
paquete, columna `SIMULADO` del CSV, banner del portal y **salvaguarda
`PREP_SIMULADO=true`** en todo método de escritura (rechazo probado:
`test_simulacion_rechaza_cuando_no_esta_habilitada`,
`test_comando_rechaza_fuera_de_simulado`).

**Evidencia reproducible (RD-003):** dos ejecuciones con los mismos
parámetros producen exactamente los mismos totales (aserción de votos por
fórmula en el test de generación). El ambiente de desarrollo conserva un
simulacro `SIM-GUB-*` como evidencia visible.

## 2. Operación (módulo `app/Modules/Operacion`)

- **`SaludService::diagnostico()`** — fuente única del criterio de salud:
  BD, migraciones pendientes, inmutabilidad en BD (14 triggers / 4 vistas),
  escritura del disk privado, caché (sondeo ida/yuelva), conector de cola,
  tokens podables y muestra de integridad SHA-256. Contexto de jornada:
  último corte por elección.
- **`sistema:salud {--json}`** — códigos de salida 0/1/2 explotables por
  monitoreo externo (cron/herramienta institucional). Prueba:
  `SaludTest::test_sistema_salud_reporta_ok_y_json_valido`.
- **Dashboard de jornada `/backoffice/salud`** — permiso `operacion.monitoreo`
  (denegación por defecto probada: capturista 403, devops_sre 200) + tarjeta
  en el dashboard. Pruebas: `test_dashboard_salud_exige_permiso_operacion_monitoreo`,
  `test_dashboard_muestra_tarjeta_de_salud_a_quen_monitorea`.
- **`prep:verificar-hashes {--muestra}`** — verificación SHA-256 de muestra de
  `ArchivoPublicado`/`ActaImagen`; **detección de corrupción probada**
  (`test_verificar_hashes_detecta_corrupcion_de_objeto_publicado`).
- **Scheduler** (`routes/console.php`): `sanctum:prune-expired` semanal y
  `prep:verificar-hashes` mensual; cortes solo con `PREP_PROGRAMAR_CORTES`.
- **`docs/RUNBOOK.md`** — entregable Gate 6: salud, jornada (checklist
  D-1/durante/cierre), respaldo + **procedimiento de restauración verificada**,
  rotación de tokens, incidentes comunes y simulacros.

## 3. Suite completa

```
Pint:      passed
PHPStan:   0 errores (nivel 7)
PHPUnit:   181 pruebas, 639 aserciones — passed
```

Nuevas en Fase 6: `SimulacionTest` (7) + `SaludTest` (5) = 12.

## 4. Mapeo al Gate 6

| Criterio | Estado | Evidencia |
|---|---|---|
| Simulacro reproduce cortes | ✅ | `simulacion:corte` genera corte publicado real |
| Concilia contra CSV de referencia | ✅ | `simulacion:conciliar` (CP-07 externo) verde |
| Datos de prueba claramente marcados | ✅ | `[SIMULADO]` en datos, LEEME, columna CSV + guard |
| Dashboard de jornada funcional | ✅ | `/backoffice/salud` + `sistema:salud` |
| Alerta probada | ✅ (nivel sistema) | códigos de salida + detección de corrupción probada; conexión a herramienta institucional: pendiente IEM |
| Restauración de respaldo verificada | ✅ (procedimiento) | RUNBOOK §5; ejecución en infraestructura IEM: pendiente externo |
| Runbooks creados | ✅ | `docs/RUNBOOK.md` |
| Pentest + reverificación | ⏳ externo | RD-088, ambiente QA/IEM (H-10) |

## 5. Pendientes trazables (no bloquean el gate de desarrollo)

1. Pentest autorizado y k6 en ambiente QA (RD-088) — cierre H-10.
2. Conexión de alertas a herramienta institucional (Prometheus/Grafana/Sentry);
   los puntos de salida existen (`--json`, exit codes, `report()`).
3. Ejecución real de restauración de respaldo en infraestructura IEM.
4. UAT con COTAPREP; DDL PostgreSQL (desarrollo en MySQL 8.4,
   `docs/DESVIACIONES_MYSQL.md`).
5. CSV de referencia del prototipo cuando la Secretaría Técnica los entregue
   (el formato 18.5 sigue siendo provisional, ABIERTO-06).
