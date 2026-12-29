# Estado de hallazgos de la auditoría del prototipo (H-01…H-10, DB-01…DB-06)

**Trazabilidad RD-003 (evidencia) y plan §5 fase 5** — seguimiento de los hallazgos
del informe de auditoría estructural/relacional integrada del prototipo v3.0
(`PREP/261212_Informe_PREP_2027_Auditoria_Estructural_Relacional_Integrada.docx`,
documento externo no incluido en el repo).

> **Nota:** los textos completos de H-01, H-08 y H-09 no están disponibles en el
> material del repositorio; su cierre requiere cotejo directo con el informe v3.0
> (pendiente de la Secretaría Técnica del COTAPREP). Los demás hallazgos están
> descritos en el DER v0.1, el Resumen Ejecutivo y la Matriz de Cumplimiento.

## Hallazgos H

| # | Hallazgo (según material del repo) | Estado | Dónde |
|---|---|---|---|
| H-01 | *(no detallado en el repo — cotejar con informe v3.0)* | ⏳ Pendiente de cotejo | — |
| H-02 | Cobertura territorial CHERÁN (ID 24): 113 vs 112 municipios | ✅ Cerrado (Fase 1) | `CoberturaService` bloquea publicación con cobertura inconsistente; vistas `v_cobertura_territorial` y `v_municipios_sin_casillas`; gate previo a cada corte (Fase 3). ABIERTO-01 pendiente de ratificación DEOE. |
| H-03 | Hallazgo de presentación/capa editorial | ✅ Atendido (Fase 4) | Portal público: layouts semánticos, tablas con `caption`/`scope`, marca `[SIMULADO]`, modo claro/oscuro. *(Descripción exacta: cotejar informe v3.0.)* |
| H-04 | C_CS vs S_CS y MR/RP poco visibles | ✅ Cerrado (Fase 3–4) | `pub_resumenes_corte` con `total_votos_mr`/`total_votos_rp` explícitos (D-05); portal muestra MR y MR+RP por separado en diputaciones (CP-04). ABIERTO-02 (semántica C_CS/S_CS) pendiente de ratificación. |
| H-05 | Hallazgo de presentación/capa editorial | ✅ Atendido (Fase 4) | Portal público (idítem H-03). *(Descripción exacta: cotejar informe v3.0.)* |
| H-06 | Truncamiento de porcentajes a 4 decimales sin formalizar | ✅ Cerrado (Fase 3) | `Support\Porcentajes::porcentajeTruncado` con aritmética entera (`intdiv`); prueba distinguible truncado-vs-redondeado (55/445 → 12.3595); documentado en LEEME 18.5 y guía del portal. ABIERTO-03 ratificado por ejemplo reproducible. |
| H-07 | Hallazgo de presentación/capa editorial | ✅ Atendido (Fase 4) | Portal público (idítem H-03). *(Descripción exacta: cotejar informe v3.0.)* |
| H-08 | *(no detallado en el repo — cotejar con informe v3.0)* | ⏳ Pendiente de cotejo | — |
| H-09 | *(no detallado en el repo — cotejar con informe v3.0)* | ⏳ Pendiente de cotejo | — |
| H-10 | Seguridad de infraestructura/API/carga no evaluada | 🔧 Baseline Fase 5–6; cierre con pentest Fase 6 (externo) | Fase 5: cabeceras de seguridad (RD-074), rate limiting API/ingesta (RD-073), MFA roles críticos, separación de funciones, tokens de servicio con ability/expiración (RD-056), inmutabilidad por trigger, hashes SHA-256 verificables, errores sin filtración (RD-077), suite `SeguridadTest`. Fase 6: monitoreo de salud (`sistema:salud`, `/backoffice/salud`), verificación programada de hashes con detección de corrupción, poda de tokens, runbook operativo (`docs/RUNBOOK.md`). Pentest autorizado y pruebas de carga en ambiente QA: Fase 6 (RD-088) — pendiente externo. Post-Fase 8: whitelist `serializable_classes` de caché (conserva la protección anti gadget-chain y corrige 500 en aciertos de caché de portal/API; `CacheSerializationTest`). |

## Hallazgos DB (modelo de datos)

| # | Hallazgo | Estado | Dónde |
|---|---|---|---|
| DB-01 | Cobertura municipal (CHERÁN) | ✅ Cerrado (Fase 1) | Catálogo con UK por número oficial + vistas de control + gate de publicación (idítem H-02). |
| DB-02 | Semántica de totales (C_CS/S_CS, MR/RP) | ✅ Estructural; ⏳ ratificación ABIERTO-02 | Columnas MR/RP explícitas (D-05) + derivationes C_CS/S_CS provisionales documentadas (`PublicacionService::calcularIndicadores`, DEV-09 en desviaciones). |
| DB-03 | Falta DER/DDL ejecutable | ✅ Entregado; ⏳ ejecución PostgreSQL en QA IEM | `AGENTS/DER_BaseDatos_PREP_v0.1.md` + `ddl_prep_2027_v0.1.sql`; adaptación MySQL 8.4 ejecutada en desarrollo (`docs/DESVIACIONES_MYSQL.md`). |
| DB-04 | `seccion_id` NULL en mesas sin sección | ✅ Cerrado (estructural) | DER §5 + DDL con columna nullable y comentario; casillas demo con/sin sección. |
| DB-05 | Hash único por elección en el prototipo | ✅ Cerrado (Fase 2) | Hash SHA-256 **por imagen real** (`oltp_actas_imagenes.hash_sha256`, check hex 64) + `imagen_hash` en snapshots + custodia encadenable (D-06). Pruebas: `ImagenServiceTest`, `SnapshotInmutableTest`. |
| DB-06 | Nulabilidad/enumeraciones/tipos sin explicitar | ✅ Cerrado (estructural) | Diccionario de datos DER §5 + enums §6 + DDL con CHECKs (33 tablas, constraints verificadas en migraciones). |

## Casos de prueba obligatorios (CP-01…CP-12) — estado

| CP | Estado | Evidencia |
|---|---|---|
| CP-01 Actas por ubicación | ⏳ Parcial | Conteos por elección visibles en portal/backoffice; universos oficiales (3/29/112) pendientes de carga real de catálogos. |
| CP-02 Cobertura municipal | ✅ | `CoberturaServiceTest` + gate de cobertura; CHERÁN ABIERTO-01 pendiente DEOE. |
| CP-03 Votos acumulados GUB | ⏳ Parcial | Agregados de entidad implementados y conciliables; texto "territorio estatal y extranjero" pendiente de ratificación editorial. |
| CP-04 MR/RP diputaciones | ✅ | `PublicacionCorteTest::test_diputaciones_sepura_mr_y_rp_sin_duplicacion` + portal (distrito MR / entidad MR+RP). |
| CP-05 Ventajas territoriales | ⏳ Pendiente Fase 4+ | Vista de ventajas por distrito/municipio no implementada (requiere catálogos reales; planeada con mapas). |
| CP-06 Porcentajes truncados | ✅ | `PublicacionCorteTest::test_porcentajes_se_truncan_no_redondean` + prueba de portal distinguible. |
| CP-07 Totales CSV vs pantalla | ⏳ Parcial | Conciliación interna (`ConciliacionService` + `prep:conciliar`) y externa vía simulacro (paquete de referencia sintético + `simulacion:conciliar`, Fase 6) en verde; contra los CSV del prototipo pendientes los CSV del expediente (externo, Secretaría Técnica). |
| CP-08 Contabilización | ✅ | `ContabilizacionValidacionTest` + regla CONTABILIZADA=1 en agregados/portal. |
| CP-09 Captura redundante | ✅ | `CapturaRedundanteTest`, `FlujoCapturaRedundanteTest`, `RpSoloCasillasEspecialesTest` + trigger ceguedad. |
| CP-10 Publicación inmutable | ✅ | `SnapshotInmutableTest` (modelo + trigger) + guards. |
| CP-11 Formato 18.5 | ✅ (estructura provisional) | `Exportacion185Test`; ABIERTO-06: ratificar contra anexo oficial del RE. |
| CP-12 Seguridad y continuidad | 🔧 Parcial | Baseline Fase 5–6 (`SeguridadTest`, cabeceras, rate limits, MFA, tokens, salud, hashes) + whitelist `serializable_classes` de caché anti gadget-chain (fix post-Fase 8, `CacheSerializationTest`); pentest + restauración real de respaldos: pendientes externos IEM. |

*Actualizado tras la Fase 8 y la migración de UI a Flux UI (suite 192 pruebas). Ver `docs/INFORME_PRUEBAS_FASE5.md` y `docs/INFORME_PRUEBAS_FASE6.md` para el detalle de pruebas ejecutadas.*