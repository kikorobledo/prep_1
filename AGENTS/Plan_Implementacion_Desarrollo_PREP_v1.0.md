# Plan de implementación del desarrollo del sistema web PREP 2027

**Proyecto:** Sistema web del Programa de Resultados Electorales Preliminares (PREP)
**Institución:** Instituto Electoral de Michoacán (IEM) — COTAPREP 2026–2027
**Versión:** v1.0 · 28-dic-2026 · **Estado:** para validación en Gate 0 (15-ene-2027)
**Naturaleza:** documento **complementario** a `Plan_desarrollo_sistema_web_PREP.md`. Las fases, el cronograma y los criterios de éxito quedan en el plan existente; este documento define **cómo se construye** (SDLC seguro), **con qué reglas** (anexo RD-xxx) y **cómo se asegura la ciberseguridad** (matriz de cumplimiento).

**Entregables hermanos (todos en `dev/`):**
- `Anexo_Reglas_Desarrollo_PREP_v1.0.md` — esquema de reglas de desarrollo numeradas (RD-001…RD-112).
- `Matriz_Cumplimiento_Seguridad_v1.0.md` — mapeo ASVS L2 / NIST SSDF / OWASP Top 10 ↔ reglas ↔ pruebas.
- `DER_BaseDatos_PREP_v0.1.md`, `ddl_prep_2027_v0.1.sql`, `Diagramas_Procesos_PREP_v0.1.md`, `Glosario_Proyecto_PREP.md`.

---

## 1. Decisiones confirmadas (traza de las sesiones de levantamiento)

| # | Dimensión | Decisión acordada |
|---|---|---|
| D-01 | Vínculo con plan vigente | Complementario; fases/gates/criterios permanecen en el plan actual |
| D-02 | Modelo de ejecución | **Solo tercero** especializado; IEM conserva rectoría, propiedad y aseguramiento |
| D-03 | Producción en jornada | **Infraestructura IEM**; el tercero opera y soporta remotamente bajo supervisión; los datos electorales y personales **no salen de instalaciones del IEM** |
| D-04 | Desarrollo | Entorno del tercero **exclusivamente con datos simulados**; IEM mantiene ambiente de aceptación aislado |
| D-05 | Marco de seguridad | OWASP **ASVS Nivel 2** + OWASP **Top 10** + NIST **SSDF**; el plan fija la base (lineamientos IEM/INE se adicionan como capa superior si existen — `[PEND-01]`) |
| D-06 | Alcance de reglas | SDLC completo: código, Git, revisión, CI/CD, dependencias, secretos, ambientes, bitácoras, incidentes y pruebas de seguridad |
| D-07 | Metodología | Híbrida: fases con **gates de aprobación** (Gate 0–7) + **sprints de 2 semanas** con incrementos verificables |
| D-08 | Herramientas | **GitHub** (repos, Actions, CodeQL, dependabot/renovate, secret scanning) |
| D-09 | PREP Casilla / CRID | **Solo integración** (API de recepción, metadatos, escáneres CATD); la app es del INE, fuera de desarrollo |
| D-10 | Datos personales | Módulo completo **privacy-by-design** (operadores, firmas en actas, listas nominales); alineación LFPDPPP/INE |
| D-11 | Pruebas de seguridad | Continuas: SAST por PR, DAST semanal, escaneo de dependencias por build; **pentest autorizado** en mayo (Fase 6) + reverificación |
| D-12 | Incidentes | Completo: severidades, guardia de jornada, canales, coordinación IEM-tercero, simulacros (Fase 6), plan de guardia (Gate 7) |
| D-13 | Versionado | **Git Flow clásico**: `main`, `develop`, `feature/*`, `release/*`, `hotfix/*`; commits y tags firmados |
| D-14 | Revisión de código | Revisión técnica **IEM (Informática)** + **auditor de seguridad independiente** antes de releases mayores y del pentest; evidencia automatizada mínima por release |
| D-15 | Entregables del tercero | Código fuente completo con historial Git, documentación técnica/operativa/usuario, scripts de despliegue y **transferencia de conocimiento** al IEM |
| D-16 | Formato | Plan maestro + anexo de reglas numeradas + matriz de cumplimiento |

## 2. Objetivo y alcance

Establecer el **marco de implementación del desarrollo** del sistema web del PREP: ciclo de vida seguro (SSDF), reglas de desarrollo obligatorias para el tercero, gobierno de la ciberseguridad, política de ambientes y datos, cadencia de pruebas, respuesta a incidentes y mecanismo de aceptación por el IEM.

**Dentro de alcance:** backoffice de operación, captura/verificación/validación, portal público, API pública, pipeline de publicación (cortes y Formato 18.5), integración con PREP Casilla/CRID/escáneres, ambientes, CI/CD, seguridad y cumplimiento.

**Fuera de alcance:** desarrollo de la app móvil PREP Casilla (ine), infraestructura de red CATD/CCV/CRID (informática IEM), marco jurídico del contrato (Secretaría Técnica).

## 3. Modelo de ejecución y gobierno

### 3.1 Roles

| Rol | Titular | Responsabilidades de seguridad y aceptación |
|---|---|---|
| **Propietario del producto** | IEM (Coordinación de Informática) | Rectoría, aprobación de gates, aceptación de releases, operación de producción |
| **Rectoría funcional** | DEOE | Validación normativa, criterios de aceptación funcionales |
| **Supervisión colegiada** | COTAPREP / Secretaría Técnica | Seguimiento, bitácora de hallazgos (H/DB), asesoría |
| **Ejecutor** | Tercero especializado | Desarrollo, soporte remoto, entrega de evidencia, cumplimiento del anexo RD |
| **Audor independiente** | Auditor externo `[PEND-02]` | Auditoría de seguridad antes de releases mayores y del pentest |
| **Operación de jornada** | IEM + tercero (guardia) | Monitoreo 24/7, atención de incidentes, guardia Gate 7 |

### 3.2 Principios de gobierno (reglas RD-001…RD-008)

1. **Soberanía del dato:** producción en infraestructura IEM; datos electorales y personales nunca salen de instalaciones del IEM (RD-060).
2. **Datos simulados fuera del IEM:** el entorno del tercero solo contiene datos sintéticos (RD-059, RD-063).
3. **Evidencia:** toda regla del anexo es verificable con evidencia reproducible (RD-004).
4. **Trazabilidad:** requisito → historia → código → prueba → evidencia (RD-007).
5. **Mínimo privilegio y separación de funciones** en cuentas, roles y ambientes (RD-005).
6. **Auditoría inmutable** de toda acción sobre actas y publicación (RD-006, RD-071).
7. **Cambio gestionado:** nada se libera fuera del proceso de gates y sprints (RD-008).
8. **Seguridad por diseño y por defecto** en cada fase del SDLC (RD-001).

## 4. SDLC seguro (alineado a NIST SSDF)

El ciclo de vida del tercero se estructura en seis grupos de prácticas SSDF, mapeados a las fases del plan vigente:

| Grupo SSDF | Prácticas clave | Reglas del anexo | Fase del plan |
|---|---|---|---|
| **PO** Preparar la organización | Requisitos de seguridad, roles, políticas | RD-001…008, RD-051…057 | Fase 0 (descubrimiento) |
| **PS** Diseñar el software | Modelo de amenazas, revisión de diseño, cripto | RD-067…078, RD-065 | Fase 0–1 |
| **PW** Producir software seguro | Codificación segura, revisión, pruebas, hardening | RD-009…050, RD-085…090 | Fase 1–5 |
| **RV** Responder a vulnerabilidades | Gestión de vulnerabilidades, parches, incidentes | RD-078, RD-098…104 | Todas + Fase 8 |

### 4.1 Activity por fase (resumen operativo)

- **Fase 0 (hasta 15-ene):** modelo de amenazas (STRIDE) del sistema y de la integración PREP Casilla/CRID; selección de auditor independiente; baseline ASVS L2; repositorio IEM; políticas de secretos y ambientes. **Gate 0.**
- **Fase 1–2:** esqueleto Laravel 13/PHP 8.6; autenticación/MFA; RBAC; catálogos; pipeline CI con SAST/dependencias/secret-scanning obligatorios. **Gate 1–2.**
- **Fase 3–4:** motor de publicación y portal; DAST semanal activo; pentest intermedio opcional. **Gate 3–4.**
- **Fase 5:** integraciones; pruebas E2E y de carga; cierre de hallazgos H/DB de seguridad. **Gate 5.**
- **Fase 6:** **pentest autorizado independiente** + reverificación; simulacro de incidente; UAT. **Gate 6.**
- **Fase 7:** congelación de código (code freeze), réplica de producción, ensayo general, checklist go/no-go. **Gate 7.**
- **Fase 8:** operación de jornada con guardia; cierre y post-mortem.

## 5. Metodología: gates + sprints

- **Sprints de 2 semanas** con incremento verificable y Demo a COTAPREP/Informática al cierre.
- **Definition of Done (DoD)** de cada historia incluye: código revisado, pruebas unitarias/funcionales verdes, SAST sin hallazgos crítico/alto, documentación actualizada y evidencia archivada (RD-090).
- **Gates** = puntos de aprobación documental del plan vigente; el tercero entrega **paquete de evidencia** por gate (ver §9).
- Calendario de sprints alineado a fases:

| Fase | Periodo | Sprints | Gate |
|---|---|---|---|
| 0 Descubrimiento | 28-dic-2026 – 15-ene-2027 | Sprint 0 | Gate 0 (15-ene) |
| 1 Base técnica y catálogos | 18-ene – 5-feb | S1–S2 | Gate 1 (5-feb) |
| 2 Núcleo operativo | 8-feb – 26-feb | S3–S4 | Gate 2 (26-feb) |
| 3 Pipeline de publicación | 1-mar – 19-mar | S5–S6 | Gate 3 (19-mar) |
| 4 Portal público | 22-mar – 9-abr | S7–S8 | Gate 4 (9-abr) |
| 5 Integración y pruebas | 12-abr – 30-abr | S9–S10 | Gate 5 (30-abr) |
| 6 Simulacros y pentest | 3-may – 21-may | S11–S12 | Gate 6 (21-may) |
| 7 Estabilización / freeze | 24-may – 4-jun | S13 | Gate 7 (4-jun) |
| 8 Operación de jornada | 6-jun – 13-jun | Guardia | Cierre |

## 6. Ambientes y política de datos

| Ambiente |Ubicación | Datos | Acceso | Propósito |
|---|---|---|---|---|
| **Desarrollo** | Infraestructura del tercero | **Solo sintéticos** (RD-059) | Tercero | Codificación y pruebas unitarias |
| **QA / aceptación** | Infraestructura IEM (aislado) | Sintéticos + catálogos oficiales | Tercero (VPN+MFA+bastión) + Informática IEM | Validación de releases antes de promoción (RD-061) |
| **Simulacros** | Equivalente a producción IEM | Datos de prueba + catálogos oficiales | IEM + tercero supervisado | Simulacros, UAT, pruebas de carga |
| **Producción** | **Infraestructura IEM** | **Reales** (RD-060) | Operación remota del tercero bajo supervisión IEM | Jornada electoral y operación |

**Flujo de promoción:** `develop` (tercero) → `release/x.y` → QA IEM (evidencia) → aprobación IEM → `main` (tag firmado) → despliegue a simulacros → producción. **Ningún dato real transita el entorno del tercero.** Los catálogos oficiales (casillas, listas nominales) se cargan solo en QA/simulacros/producción IEM; las cuentas de operador en QA/simulacros son sintéticas.

## 7. Línea base de ciberseguridad

Baseline **OWASP ASVS L2** + **OWASP Top 10** + **NIST SSDF**, detallada en la `Matriz_Cumplimiento_Seguridad_v1.0.md`. Controles estructurales no negociables:

- **MFA** obligatorio para roles críticos y para todo acceso a repositorio/CI-CD/ambientes (RD-054, RD-067).
- **Cifrado** en tránsito (TLS 1.2+, HSTS) y en reposo (BD, objetos, respaldos) (RD-069).
- **Hash SHA-256** por imagen de acta y por paquete publicado, verificable (RD-070).
- **Auditoría inmutable** append-only de acciones sobre actas y publicación (RD-071, RD-081).
- **Separación de funciones** en el sistema: captura ≠ verificación ≠ publicación (RD-068).
- **Portal/API leen solo la capa de publicación** (`pub`), aislada de la captura (RD-065).
- **Gestión de secretos** centralizada, con rotación y revocación (RD-051…057).
- **Cadena de suministro**: SBOM por build, dependencias sin CVE crítico en producción, artefactos firmados (RD-038…050).

## 8. Cadencia de pruebas de seguridad

| Prueba | Frecuencia | Herramienta sugerida | Bloqueante |
|---|---|---|---|
| SAST | Cada PR | GitHub CodeQL | Sí (crítico/alto) |
| Secret scanning | Cada PR + pre-commit | gitleaks / GitHub | Sí |
| Escaneo de dependencias | Cada build | GitHub Dependabot / Renovate + OSV | Sí (CVE crítico) |
| Análisis estático de código | Cada PR | Larastan/PHPStan (nivel definido `[PEND-03]`) | Sí |
| DAST | Semanal + por release mayor | ZAP / tooling institucional | No (hallazgos se rastrean) |
| Pruebas de carga | Fase 5–6 | k6/JMeter | Sí (capacidad jornada) |
| Pentest independiente autorizado | Mayo (Fase 6) | Auditor externo `[PEND-02]` | Sí (critical/high cerrados antes de Gate 7) |
| Reverificación de hallazgos | Tras pentest y tras cada corrección | Auditor + IEM | Sí |

**Reglas de enfrentamiento (RoE) del pentest:** autorización escrita del IEM, alcance y ventana definidos, entorno de simulacros (no producción con datos reales), prohibición de prueba de denegación de servicio en producción, manejo de evidencia bajo confidencialidad.

## 9. Entregables del tercero y aceptación

### 9.1 Por release (paquete de evidencia, RD-106)

1. Código fuente completo con historial Git (repositorio IEM como fuente de verdad).
2. SBOM (CycloneDX) del artefacto.
3. Artefacto firmado con hash SHA-256 verificable.
4. Evidencia de CI: SAST, dependencias, secret-scanning, pruebas unitarias/funcionales.
5. Documentación técnica/operativa/de usuario actualizada.
6. Scripts de despliegue e infraestructura como código.
7. Matriz de trazabilidad requisito→prueba→evidencia del incremento.

### 9.2 Aceptación por gate

El IEM (Informática) + COTAPREP (según aplique) firman la aceptación de cada gate contra los criterios del plan vigente y del anexo RD. Un gate **no** se aprueba con hallazgos de seguridad crítico/alto abiertos (RD-109).

### 9.3 Transferencia de conocimiento y estrategia de salida (RD-108, RD-111)

Programa de transferencia al IEM (sesiones, grabaciones, runbooks) durante Fases 5–7, para que el IEM pueda operar y evolucionar el sistema sin dependencia permanente del tercero. Al término del contrato: devolución de código/datos y certificación de borrado en entornos del tercero (RD-112).

## 10. Protección de datos personales (privacy-by-design)

- **Minimización:** solo datos necesarios para la fin electoral (RD-092).
- **Cifrado** de datos personales en tránsito y reposo (RD-093).
- **Retención y borrado seguro** definidos por fin del proceso + plazo legal (RD-094).
- **Alineación LFPDPPP/INE:** aviso de privacidad, derechos ARCO, roles responsable (IEM) / encargado (tercero) (RD-095).
- **Acceso por rol y bitácora** a datos de operadores (RD-096).
- **Brecha de datos personales = incidente S1/S2** con notificación conforme a norma `[PEND-04 plazo]` (RD-097).
- Datos de operadores **solo** en producción/DR IEM; cuentas sintéticas en QA/simulacros.

## 11. Respuesta a incidentes y guardia de jornada

### 11.1 Severidades y tiempos `[PEND-05]`

| Nivel | Definición | Respuesta | Notificación IEM |
|---|---|---|---|
| **S1** | Compromiso de integridad/disponibilidad de resultados o datos personales | Inmediata | ≤ 30 min |
| **S2** | Falla funcional grave sin compromiso de integridad | ≤ 1 h | ≤ 2 h |
| **S3** | Falla parcial con mitigación | ≤ 4 h | ≤ 24 h |
| **S4** | Menor / cosmético | Siguiente sprint | Reporte semanal |

### 11.2 Guardia de jornada (Gate 7 / Fase 8)

- Turnos 24/7 del 5-al 13 de junio, con personal del tercero **y** contraparte IEM.
- Canal dedicado ( Sala de situación ), escalation matricial, runbooks por tipo de falla.
- **Simulacro de incidente** obligatorio en Fase 6 (RD-103); al menos uno involucra conmutación a segundo CCV y operación degradada.
- Post-mortem y acciones correctivas rastreadas a cierre (RD-101, RD-102).

## 12. Requisitos mínimos del instrumento jurídico (propuesta a Secretaría Técnica)

Cláusulas que el plan recomienda incluir en el contrato con el tercero:

1. Propiedad del IEM sobre todo el código, datos y documentación entregados.
2. Obligación de cumplimiento del anexo RD-001…RD-112 como anexo técnico del contrato.
3. Derechos de auditoría del IEM y del auditor independiente; acceso al repositorio y a evidencia.
4. Cláusulas LFPDPPP de encargado de datos; prohibición de uso secundario del dato.
5. Obligación de notificación de incidentes en los plazos del §11.
6. Confidencialidad y compromiso individual de colaboradores; baja inmediata con revocación de accesos.
7. Estrategia de salida y transferencia de conocimiento; certificación de borrado.
8. Prohibición de subcontratación sin autorización; cadena de suministro responsable.

## 13. Métricas y KPI de seguridad (reporte a COTAPREP)

| KPI | Meta | Fuente |
|---|---|---|
| Hallazgos SAST crítico/alto abiertos | 0 en cada release | CodeQL |
| Dependencias con CVE crítico en producción | 0 | SBOM + escaneo |
| MTTR por severidad de vulnerabilidad | Crítico ≤ 7 d, Alto ≤ 30 d `[PEND-06]` | Backlog de seguridad |
| Cumplimiento ASVS L2 | ≥ 95% de requisitos aplicables | Matriz de cumplimiento |
| Cobertura de pruebas en módulos críticos | ≥ `[PEND-07]` | CI |
| Hallazgos de pentest critical/high abiertos al Gate 7 | 0 | Auditor |
| Disponibilidad del portal en jornada | ≥ `[PEND-08]` | Monitoreo |
| Simulacros de incidente realizados | ≥ 1 antes de Gate 6 | Bitácora |

## 14. Riesgos (complementa plan vigente §9)

| Riesgo | Impacto | Mitigación (regla) |
|---|---|---|
| Dependencia de persona clave del tercero | Medio | Transferencia de conocimiento + documentación viva (RD-108, RD-111) |
| Cadena de suministro comprometida | Alto | SBOM, escaneo, artefactos firmados, pinning (RD-038…050) |
| Filtración de dato desde entorno del tercero | Alto | Datos solo simulados fuera del IEM (RD-059, RD-063) |
| Release sin evidencia suficiente | Medio | Paquete de evidencia obligatorio por gate (RD-106) |
| Pentest tardío | Alto | Pentest en Fase 6 + reverificación; SAST continuo desde Fase 1 |
| Congelamiento incumplido | Alto | Code freeze Gate 7 + rama hotfix controlada (RD-066) |
| Brecha de dato personal | Alto | Privacy-by-design + incidentes S1/S2 (RD-091…097) |

## 15. Decisiones pendientes `[PEND-xx]` (ratificar en Gate 0)

| ID | Asunto | Responsable |
|---|---|---|
| PEND-01 | ¿Existen lineamientos IEM/INE de seguridad aplicables como capa superior? | DEOE / Informática |
| PEND-02 | Selección del auditor de seguridad independiente | Informática / Secretaría Técnica |
| PEND-03 | Nivel de Larastan/PHPStan exigido | Informática |
| PEND-04 | Plazo de notificación de brecha de datos personales | Secretaría Técnica / Jurídico |
| PEND-05 | Tiempos de respuesta/notificación por severidad | Informática / Tercero |
| PEND-06 | SLA de remediación por severidad | Informática |
| PEND-07 | % de cobertura de pruebas en módulos críticos | Informática |
| PEND-08 | Objetivo de disponibilidad del portal en jornada | Informática |
| PEND-09 | RTO/RPO y estrategia de respaldos | Informática |
| PEND-10 | Fecha/hora exacta de code freeze (Gate 7) | COTAPREP / Consejo General |

## 16. Referencias cruzadas

- Fases, gates, cronograma, casos de prueba (CP-01…CP-12) y riesgos: `Plan_desarrollo_sistema_web_PREP.md`.
- Reglas obligatorias: `Anexo_Reglas_Desarrollo_PREP_v1.0.md` (RD-001…RD-112).
- Cumplimiento y trazabilidad de seguridad: `Matriz_Cumplimiento_Seguridad_v1.0.md`.
- Modelo de datos y DDL: `DER_BaseDatos_PREP_v0.1.md`, `ddl_prep_2027_v0.1.sql`.
- Procesos del sistema: `Diagramas_Procesos_PREP_v0.1.md`.
- Términos: `Glosario_Proyecto_PREP.md`.

---
*Documento generado como entregable de Fase 0. Su cumplimiento es verificable vía el anexo RD y la matriz de seguridad; toda excepción debe quedar registrada y aprobada por el IEM (RD-008).*
