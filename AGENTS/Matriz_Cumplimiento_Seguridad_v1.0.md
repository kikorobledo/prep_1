# Matriz de Cumplimiento de Seguridad — Sistema web PREP 2027

**Versión:** v1.0 · 28-dic-2026 · **Estado:** para validación en Gate 0
**Vínculo:** anexo del `Plan_Implementacion_Desarrollo_PREP_v1.0.md` y de `Anexo_Reglas_Desarrollo_PREP_v1.0.md`.
**Propósito:** demostrar cómo las reglas de desarrollo (RD-001…RD-112) satisfacen OWASP ASVS Nivel 2, NIST SSDF y OWASP Top 10, y cómo se trazan a las pruebas del proyecto (CP-01…CP-12) y a los hallazgos de auditoría (H/DB).

**Cómo leer:** cada requisito del marco se mapea a una o más reglas RD, con su método de verificación y el gate/fase donde se evidencia. El cumplimiento a nivel de requisito individual se verifica con el paquete de evidencia de cada release (RD-106); esta matriz es el mapa de gobierno.

**Marcas:** ✅ regla definida · 🔧 requiere herramienta/proceso en Fase 0–1 · ⏳ pendiente de parámetro `[PEND-xx]`.

---

## A. OWASP ASVS v4 — Nivel 2 (por capítulo)

| Cap. ASVS | Requisito (resumen L2) | Reglas RD | Verificación | Evidencia en |
|---|---|---|---|---|
| **V1** Arquitectura, diseño y modelado de amenazas | Modelo de amenazas, revisión de diseño segura | RD-001, RD-065 | Modelo STRIDE por fase; revisión de diseño | Gate 0–1 🔧 |
| **V2** Autenticación | Contraseñas robustas, bloqueo fuerza bruta, MFA roles críticos, recuperación segura | RD-067, RD-054 | Pruebas ASVS V2; política MFA | Fase 1–2 ✅ |
| **V3** Gestión de sesiones | Expiración, revocación, cookies HttpOnly/Secure/SameSite, logout efectivo | RD-076 | Pruebas ASVS V3 | Fase 1–2 ✅ |
| **V4** Control de acceso | RBAC verificado en servidor, denegación por defecto, separación de funciones | RD-068, RD-005 | Pruebas de autorización cruzada; matriz de roles | Fase 1–2 ✅ |
| **V5** Validación, interoperabilidad y saneamiento | Validación de entrada en servidor, esquemas explícitos, saneamiento de salida | RD-011, RD-072 | Pruebas de validación; SAST | Fase 1–5 ✅ |
| **V6** Criptografía almacenada | Cifrado en reposo (BD, objetos, respaldos), algoritmos estándar, gestión de claves | RD-069, RD-070 | Inventario de cifrado; prueba de hash | Fase 1–3 ✅ |
| **V7** Errores, logging y monitoreo | Errores sin filtración, logs estructurados, monitoreo de anomalías | RD-016, RD-077, RD-079…084 | Prueba de errores; dashboard; revisión de logs | Fase 2–6 ✅ |
| **V8** Protección de datos | Minimización, cifrado de datos personales, retención/borrado, privacy-by-design | RD-091…097 | Inventario de datos; política de retención | Fase 1–5 ✅ ⏳PEND-04 |
| **V9** Comunicaciones | TLS 1.2+, HSTS, certificación de certificados, segmentación | RD-069, RD-065 | Prueba TLS; revisión de red | Fase 1–3 ✅ |
| **V10** Código malicioso / build y despliegue seguro | Cadena de suministro, artefactos firmados, SBOM, sin dependencias obsoletas | RD-035…050, RD-038 | SBOM; firma de artefactos; escaneo | Fase 1–5 ✅ |
| **V11** Lógica de negocio | Reglas críticas (captura, contabilización, publicación) protegidas y probadas | RD-030, RD-068 | Pruebas de lógica (CP-08, CP-09, CP-10) | Fase 2–5 ✅ |
| **V12** Archivos y recursos | Upload seguro, control de acceso a archivos, almacenamiento fuera de webroot | RD-015, RD-075 | Prueba de upload malicioso; acceso a imagen | Fase 2–4 ✅ |
| **V13** API y servicios web | Rate limiting, versión, autenticación de integraciones (PREP Casilla/CRID) | RD-073, RD-011 | Pruebas de API; RoE de integración | Fase 3–5 🔧 |
| **V14** Configuración | Hardening, 12-factor, IaC, sin credenciales por defecto | RD-064, RD-042, RD-012 | Revisión de configuración; DAST | Fase 1–5 ✅ |

**Cobertura ASVS L2:** 14/14 capítulos mapeados a reglas RD. La verificación requisito a requisito se ejecuta con el paquete de evidencia por release y se audita por muestreo (RD-004, RD-032).

## B. NIST SSDF v1.1 (por grupo de prácticas)

| Grupo SSDF | Práctica | Reglas RD | Verificación | Fase |
|---|---|---|---|---|
| **PO** Preparar la organización | PO.1 Requisitos de seguridad; PO.2 Roles; PO.3 Toolchain; PO.5 Ambientes | RD-001, plan §3/§7, RD-009, RD-058 | Plan aprobado; matriz de roles; políticas | 0 |
| **PS** Diseño seguro | PS.1 Modelado de amenazas y revisión de diseño; PS.2 Verificación; PS.3 Reutilización segura | RD-001, RD-065, RD-045…050 | Modelo STRIDE; revisión de diseño | 0–1 |
| **PW** Producir software seguro | PW.1 Defaults seguros y verificación; PW.2 Revisión de código; PW.4 Pruebas; PW.5 Hardening; PW.6/7 Entrada y errores | RD-009…018, RD-029…034, RD-064, RD-085…090 | CI con checks; revisión por pares; DoD | 1–5 |
| **RV** Responder a vulnerabilidades | RV.1 Identificación; RV.2 Confirmación; RV.3 Análisis; RV.4 Remediación | RD-034, RD-078, RD-085…089, RD-098…104 | Backlog de seguridad; SLA; reverificación | Todas |

## C. OWASP Top 10 (edición 2021; se actualiza a la versión vigente ratificada en Gate 0 `[PEND-11]`)

| # | Riesgo | Reglas RD que mitigantes | Prueba que lo valida |
|---|---|---|---|
| A01 | Control de acceso roto | RD-068, RD-005, RD-075 | Pruebas de autorización cruzada; CP-10 |
| A02 | Fallos criptográficos | RD-069, RD-070 | Prueba TLS; verificación de hash SHA-256 |
| A03 | Inyección | RD-011, RD-013, RD-072 | SAST (CodeQL); pruebas de inyección |
| A04 | Diseño inseguro | RD-001 (modelo de amenazas) | Revisión de diseño por gate |
| A05 | Configuración de seguridad incorrecta | RD-064, RD-042, RD-074 | DAST; revisión de hardening |
| A06 | Componentes vulnerables/desactualizados | RD-017, RD-045…050, RD-078 | Escaneo de dependencias por build |
| A07 | Fallos de identificación y autenticación | RD-067, RD-054 | Pruebas ASVS V2/V3; MFA |
| A08 | Fallos de integridad de software y datos | RD-038, RD-039, RD-050 | Firma de artefactos; SBOM; hash verificable |
| A09 | Fallos de logging y monitoreo | RD-071, RD-079…084 | Revisión de logs; simulacro de alerta (RD-082) |
| A10 | SSRF | RD-011 (allowlist de salidas), RD-065 | Pruebas SSRF en integraciones CRID/PREP Casilla |

## D. Trazabilidad con pruebas del proyecto y hallazgos de auditoría

| Origen | Requisito/hallazgo | Reglas RD que lo cubren | Estado |
|---|---|---|---|
| **CP-10** | Publicación inmutable; imagen y hash verificables | RD-006, RD-070, RD-071, RD-038 | ✅ definido; prueba en Fase 3 |
| **CP-11** | Formato 18.5 íntegro (nombres, estructura, hash) | RD-038, RD-039, RD-050 | ✅ definido; prueba en Fase 3 |
| **CP-12** | Seguridad y continuidad (OWASP, respaldos, monitoreo) | RD-085…090, RD-098…104, RD-062 | ✅ definido; pentest Fase 6 |
| **CP-08 / CP-09** | Contabilización y captura redundante íntegras | RD-030, RD-068 | ✅ definido; prueba Fase 2 |
| **H-10** | Seguridad de infraestructura/API/carga no evaluada | Baseline ASVS L2 completo + RD-088 (pentest) | 🔧 se cierra con pentest Fase 6 |
| **DB-05** | Hash individual por imagen real + trazabilidad | RD-070, RD-071, RD-081 | ✅ definido en DER/DDL |
| **DB-03** | Entrega de DER/DDL | DER v0.1 + DDL v0.1 | ✅ entregado (pendiente ejecución en servidor) |
| **DB-01/02** | Cobertura territorial y semántica de totales | Reglas de datos del DER + RD-011 (validación) | ⏳ ABIERTO-01/02 del DER |

## E. KPI de seguridad (reporte a COTAPREP)

| KPI | Meta | Regla asociada | Fuente |
|---|---|---|---|
| Hallazgos SAST crítico/alto abiertos | 0 por release | RD-085 | CodeQL |
| Dependencias con CVE crítico en producción | 0 | RD-047 | SBOM + escaneo |
| MTTR vulnerabilidad crítica / alta | ≤ 7 d / ≤ 30 d `[PEND-06]` | RD-078 | Backlog de seguridad |
| Cumplimiento ASVS L2 (requisitos aplicables) | ≥ 95% | RD-003, RD-106 | Matriz (este doc) + evidencia |
| Cobertura de pruebas en módulos críticos | ≥ `[PEND-07]` | RD-090 | CI |
| Critical/high de pentest abiertos al Gate 7 | 0 | RD-089 | Auditor |
| Disponibilidad del portal en jornada | ≥ `[PEND-08]` | RD-082 | Monitoreo |
| Simulacros de incidente previos a Gate 6 | ≥ 1 | RD-103 | Bitácora |
| Releases con paquete de evidencia completo | 100% | RD-106 | Checklist de paquete |

## F. Pendientes que afectan esta matriz

| ID | Asunto | Gate |
|---|---|---|
| PEND-01 | Lineamientos IEM/INE como capa superior (adicionar al baseline) | 0 |
| PEND-02 | Selección del auditor independiente | 0 |
| PEND-03 | Nivel Larastan/PHPStan exigido | 0 |
| PEND-04 | Plazo de notificación de brecha de datos personales | 0 |
| PEND-06 | SLA de remediación por severidad | 0 |
| PEND-07 | % cobertura de pruebas en módulos críticos | 0 |
| PEND-08 | Objetivo de disponibilidad en jornada | 0 |
| PEND-11 | Actualizar mapeo a la versión vigente de OWASP Top 10 ratificada | 0 |

---

### Reglas de operación de la matriz

1. **Revisión por gate:** en cada gate se verifica que los capítulos/prácticas comprometidos de la fase tienen evidencia archivada.
2. **Cambio de marco:** si el IEM ratifica lineamientos adicionales (PEND-01) o una nueva versión de Top 10 (PEND-11), esta matriz se actualiza y re-mapea sin cambiar las reglas RD.
3. **Excepciones:** toda excepción a una regla se registra y aprueba por escrito (RD-008) y se refleja aquí como "excepción vigente" con fecha tope.
4. **Auditoría:** el auditor independiente (RD-032) usa esta matriz como guía de muestreo; sus hallazgos entran al backlog (RD-034) y se reverifican (RD-089).

*Documento de gobierno de ciberseguridad del proyecto. Su cumplimiento es condición de aceptación de cada gate (RD-109).*
