# Checklist go/no-go — Gate 7 (producción)

**Fase 7 — Estabilización y salida a producción.** Hito: **4 de junio de 2027**.
Decisión: **GO / GO condicionado / NO-GO** para el despliegue en producción
antes de la jornada electoral (6 de junio de 2027).

Participantes: Coordinación de Informática, DEOE, Seguridad de la
Información y COTAPREP (ver bloque de firmas).

> Convención: ✅ cumplido en el repositorio · 🔧 procedimiento definido,
> ejecución en ambiente IEM · ⏳ pendiente externo trazable · ❌ bloqueante.

---

## A. Gates funcionales 0–6

| Gate | Criterio | Estado | Evidencia |
|---|---|---|---|
| 0 | Alcance y arquitectura aprobados | ⏳ | `AGENTS/` (plan, DER v0.1, matriz de cumplimiento); firma DEOE/Coordinación/COTAPREP |
| 1 | Catálogos + carga simulada + UI validada | ✅ | 33 tablas, 14 triggers, 4 vistas; importador CSV `catalog:import`; seeders demo |
| 2 | Flujo de captura redundante E2E | ✅ | Máquina de estados, acopio, imágenes hash, captura ciega, contabilización; `MaquinaEstadosActaTest`, `CapturaRedundanteTest`, `FlujoCapturaRedundanteTest` |
| 3 | Paquete 18.5 generado y conciliado | ✅ | Cortes versionados, snapshots inmutables, agregados CONTABILIZADA=1 (CP-04), truncamiento (CP-06), ZIP/CSV/LEEME con hashes (CP-11), conciliación interna; `PublicacionCorteTest`, `ConciliacionTest`, `Exportacion185Test` |
| 4 | Portal público navegable | ✅ | Portal `/portal` (solo `pub`), resultados, actas, "Tu Sección", cortes, guía; `PortalTest` (aserción query-log) |
| 5 | Pruebas funcionales, carga y seguridad | 🔧 | `IngestaTest`, `SeguridadTest`, `FlujoEndToEndTest`, k6 (`tests/load/jornada.k6.js`) — ejecución k6 y pentest en QA IEM: ⏳ |
| 6 | Simulacros exitosos + runbooks | ✅ | Módulo Simulación (generar/corte/conciliar/cargar, CP-07 externo), módulo Operación (salud, hashes), `docs/RUNBOOK.md`, `docs/INFORME_PRUEBAS_FASE6.md` |

## B. Calidad y pruebas

| Ítem | Estado | Evidencia |
|---|---|---|
| Suite verde | ✅ | `composer test`: 183 pruebas / Pint / PHPStan nivel 7 (0 errores) |
| CI por PR (RD-036) | 🔧 | Workflow en `.github/` (pruebas, SAST, dependencias, secretos); habilitación en GitHub IEM: ⏳ |
| Pruebas de carga (k6) | ⏳ | Script listo; ejecución en ambiente QA IEM (RD-088) |
| E2E Playwright | ⏳ | Pendiente (recorridos portal/backoffice en QA) |
| Accesibilidad automatizada | ⏳ | Pendiente axe/Lighthouse en QA |
| UAT COTAPREP | ⏳ | Ambiente IEM; guion basado en `docs/RUNBOOK.md` + simulacros |

## C. Seguridad

| Ítem | Estado | Evidencia |
|---|---|---|
| Baseline ASVS L2 | 🔧 | `docs/INFORME_PRUEBAS_FASE5.md` §3; cierre con pentest: ⏳ |
| Cabeceras + rate limiting (RD-073/074) | ✅ | Middleware `SecurityHeaders` global; limiters `api`/`ingesta` |
| MFA roles críticos (RD-054/067) | ✅ | Middleware `mfa`; `BackofficeAccesoTest` |
| Separación de funciones (RD-005/068) | ✅ | Denegación por defecto por permiso; `AutorizaPermisos` |
| Tokens de servicio (RD-056) | ✅ | `prep:token-servicio`, ability + expiración, poda programada |
| Inmutabilidad + hashes (RD-070, CP-10) | ✅ | Triggers de BD, snapshots, `prep:verificar-hashes` con detección de corrupción probada |
| Errores sin filtración (RD-077) | ✅ | `SeguridadTest` |
| Pentest autorizado (RD-088) | ⏳ | Ambiente QA IEM — bloquea GO pleno, no GO condicionado con compensaciones |

## D. Datos y catálogos

| Ítem | Estado | Evidencia |
|---|---|---|
| Catálogos oficiales vía ETL | 🔧 | `catalog:import` (CSV IEM/INE); ejecución con datos oficiales D-2: ⏳ |
| Congelamiento de datos | 🔧 | `docs/CONGELAMIENTO.md` (registros SHA-256, correcciones versionadas) |
| Cobertura territorial (H-02) | 🔧 | Gate `CoberturaService` activo; cotejo CHERÁN con DEOE (ABIERTO-01): ⏳ |
| Datos sintéticos fuera de producción | ✅ | `PREP_SIMULADO=false` en producción (`.env.example`); datos `SIM-*` solo en simulacro |
| ABIERTOS ratificados | ⏳ | ABIERTO-01/02/03/06 (ver `docs/HALLAZGOS_ESTADO.md`); los provisionales tienen trazabilidad y por defecto conservador |

## E. Operación

| Ítem | Estado | Evidencia |
|---|---|---|
| Runbook aprobado | 🔧 | `docs/RUNBOOK.md`; aprobación en revisión COTAPREP: ⏳ |
| Respaldo + restauración verificada | 🔧 | Procedimiento RUNBOOK §5; ejecución real en infraestructura IEM: ⏳ |
| Monitoreo activo | ✅ | `sistema:salud` (exit 0/1/2, `--json`), `/backoffice/salud`, scheduler |
| Plan de guardia | 🔧 | `docs/PLAN_GUARDIA.md`; nombres/contactos IEM: ⏳ |
| Ensayo general | ✅ | `prep:ensayo-general` (7 pasos con veredicto); repetir en réplica D-1: 🔧 |

## F. Dependencias externas

| Ítem | Estado | Responsable |
|---|---|---|
| Instrumento jurídico con el tercero (feb 2027) | ⏳ | COTAPREP/Secretaría Técnica |
| RoE llamadas salientes CRID/PREP Casilla (A10/SSRF) | ⏳ | Seguridad + Coordinación |
| Infraestructura IEM (MySQL/PostgreSQL, disk, backups, monitoreo) | ⏳ | Coordinación de Informática |
| CSV de referencia del prototipo | ⏳ | Secretaría Técnica COTAPREP |
| DDL PostgreSQL (hoy MySQL 8.4 en desarrollo) | 🔧 | `docs/DESVIACIONES_MYSQL.md` |

---

## Reglas de decisión

- **GO:** A–E sin ❌ ni 🔧 pendiente de ejecución crítica; pentest sin
 hallazgos críticos abiertos; dependencias F con fecha confirmada.
- **GO condicionado:** hallazgos menores con plan de remediación fechado y
  compensaciones operativas (p. ej. monitoreo manual reforzado); documentar
  en acta firmada.
- **NO-GO:** cualquier ❌, pentest con crítico abierto, catálogos oficiales
  no cargados/congelados, o restauración de respaldo sin verificar.

## Firmas

| Rol | Nombre | Fecha | Decisión |
|---|---|---|---|
| Coordinación de Informática | | | |
| DEOE | | | |
| Seguridad de la Información | | | |
| COTAPREP | | | |
