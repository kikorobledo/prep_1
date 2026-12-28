# Anexo de Reglas de Desarrollo — Sistema web PREP 2027

**Versión:** v1.0 · 28-dic-2026 · **Estado:** para validación en Gate 0
**Vínculo:** anexo técnico del `Plan_Implementacion_Desarrollo_PREP_v1.0.md`. Estas reglas son **obligatorias** para el tercero especializado y verificables con evidencia. Cada regla indica su método de verificación. Las excepciones requieren aprobación escrita del IEM y registro en bitácora (RD-008).

**Convención:** RD-### · **Título:** Obligación. _Verificación: evidencia/método._

---

## A. Principios generales

- **RD-001 — Seguridad por diseño y por defecto:** la seguridad se define en diseño (modelo de amenazas por fase) y todo componente nace con el control más restrictivo que no rompa la función. _Verificación: modelo de amenazas (STRIDE) por fase; revisión de diseño en Gate 0–1._
- **RD-002 — Rectoría del IEM:** todo código, dato y artefacto es propiedad del IEM y vive en el repositorio oficial del IEM; el tercero trabaja como colaborador, nunca como propietario. _Verificación: organización GitHub del IEM; contrato (§12 del plan)._
- **RD-003 — Cumplimiento verificable:** ninguna regla se declara cumplida sin evidencia reproducible archivada por release. _Verificación: paquete de evidencia (RD-106)._
- **RD-004 — Evidencia sobre declaración:** cada afirmación de cumplimiento se acompaña de artifact (log, reporte, firma, hash). _Verificación: auditoría de muestreo del auditor independiente._
- **RD-005 — Mínimo privilegio y separación de funciones:** cuentas, roles, claves y accesos se otorgan al mínimo necesario; captura, verificación, validación y publicación son roles distintos e incompatibles. _Verificación: matriz de roles; prueba de que un rol no ejecuta funciones de otro._
- **RD-006 — Auditoría inmutable:** toda acción sobre actas, capturas, validaciones y publicación queda registrada en bitácora append-only no modificable. _Verificación: trigger de inmutabilidad en BD; prueba de que UPDATE/DELETE es rechazado._
- **RD-007 — Trazabilidad extremo a extremo:** todo requisito se rastrea historia → código (commits/PR) → prueba → evidencia. _Verificación: matriz de trazabilidad por incremento._
- **RD-008 — Cambio gestionado:** ningún cambio entra a producción fuera del flujo de gates y sprints; toda excepción se registra, se justifica y la aprueba el IEM. _Verificación: bitácora de excepciones; historial de ramas._

## B. Stack y estándares de código

- **RD-009 — Stack ratified:** Laravel 13, PHP 8.6+, Livewire 4, Tailwind 4, PostgreSQL 16, Redis; cualquier desviación se autoriza por escrito. _Verificación: composer.json/package.json; Gate 0._
- **RD-010 — Estilo y análisis estático:** código conforme a PSR-12 y analizado con Larastan/PHPStan en el nivel definido `[PEND-03]`; sin warnings en CI. _Verificación: pipeline obligatorio por PR._
- **RD-011 — Validación de entrada:** toda entrada (usuario, API, archivos, PREP Casilla/CRID) se valida y normaliza en servidor con esquemas explícitos; nunca se confía en el cliente. _Verificación: pruebas de validación; SAST._
- **RD-012 — Sin secretos en código:** credenciales, claves y tokens nunca se escriben en código; se inyectan por variables de entorno/gestor de secretos. _Verificación: secret scanning (RD-051)._
- **RD-013 — Acceso a datos seguro:** solo consultas parametrizadas/Eloquent; prohibida la concatenación de SQL; migraciones versionadas y reversibles. _Verificación: SAST; revisión de migraciones._
- **RD-014 — Defensas de framework habilitadas:** CSRF, rate limiting, cabeceras de seguridad y escaping de salida activados y probados. _Verificación: pruebas de seguridad; DAST._
- **RD-015 — Carga de archivos segura:** validación de tipo MIME real, tamaño máximo, almacenamiento fuera del webroot y hash SHA-256 por archivo (imágenes de acta). _Verificación: pruebas de upload malicioso; hash verificable._
- **RD-016 — Errores sin filtración:** manejo global de errores sin revelar stack traces, rutas ni datos; páginas de error seguras. _Verificación: prueba de manipulación de errores; DAST._
- **RD-017 — Dependencias bloqueadas:** versiones fijadas (composer.lock, package-lock.json); sin paquetes sin mantenimiento en producción. _Verificación: escaneo de dependencias por build._
- **RD-018 — Código documentado y legible:** PHPDoc en interfaces públicas, nombres autodescriptivos, sin código muerto; la legibilidad es requisito de revisión. _Verificación: checklist de revisión (RD-033)._

## C. Control de versiones (Git Flow clásico)

- **RD-019 — Repositorio oficial único:** GitHub del IEM es la fuente de verdad; el trabajo del tercero ocurre como colaborador con accesos mínimos. _Verificación: configuración de organización y equipos._
- **RD-020 — Git Flow:** ramas `main` (producción), `develop` (integración), `feature/*`, `release/*`, `hotfix/*`; ciclo de vida definido y sin ramas eternas. _Verificación: modelo de ramas en repo; revisión por release._
- **RD-021 — Ramas protegidas:** `main` y `develop` exigen PR, al menos un approval y checks de CI en verde; sin push directo ni force-push. _Verificación: branch protection de GitHub._
- **RD-022 — Aprobaciones de merge:** merge a `develop` con revisión de par (tercero); merge a `main`/release con aprobación de Informática IEM (RD-031). _Verificación: rulesets de GitHub._
- **RD-023 — Commits y tags firmados:** todo commit y tag de release va firmado (GPG/Sig); tags inmutables. _Verificación: verificación de firma en GitHub._
- **RD-024 — Mensajes de commit:** formato Conventional Commits; referencia a historia/ticket. _Verificación: lint de commits en CI._
- **RD-025 — Historial limpio:** merges por squash/rebase según política definida; sin commits de "wip" en `main`/`develop`. _Verificación: revisión de historial por release._
- **RD-026 — Repo sin secretos ni artefactos:** `.gitignore` excluye secretos, binarios y datos; gitleaks en pre-commit y CI. _Verificación: secret scanning._
- **RD-027 — Checks obligatorios:** el pipeline (RD-036) es requisito de merge; no se puede omitir sin excepción aprobada (RD-008). _Verificación: required status checks._
- **RD-028 — Acceso al repo mínimo y auditado:** MFA obligatorio, accesos por equipo/rol, revisión periódica de colaboradores y claves. _Verificación: auditoría de accesos GitHub._

## D. Revisión de código y auditoría

- **RD-029 — Revisión por pares:** todo PR recibe al menos una revisión de pares del tercero antes de la revisión del IEM. _Verificación: approvals en PR._
- **RD-030 — Doble revisión en código crítico:** autenticación, autorización, captura/verificación, publicación, hashes y gestión de permisos requieren doble revisor + checklist de seguridad. _Verificación: checklist firmado por revisores._
- **RD-031 — Revisión del IEM por release:** Informática IEM revisa diff y evidencia automatizada antes de promover a `main`. _Verificación: acta de revisión por release._
- **RD-032 — Auditoría independiente:** auditor externo de seguridad audita antes de releases mayores y del pentest (Fase 6). _Verificación: informe de auditoría `[PEND-02]`._
- **RD-033 — Checklist de revisión:** cada revisión cubre OWASP Top 10, ASVS aplicable, ausencia de secretos, pruebas presentes y manejo de errores. _Verificación: plantilla de checklist en PR._
- **RD-034 — Hallazgos rastreados:** todo hallazgo de revisión/auditoría se registra en backlog con responsable y fecha; nada se cierra sin reverificación. _Verificación: bitácora de hallazgos._

## E. CI/CD (GitHub Actions)

- **RD-035 — Pipeline como código:** los workflows viven versionados en el repo y pasan por revisión como cualquier código. _Verificación: `.github/workflows` en PR._
- **RD-036 — Checks obligatorios por PR:** pruebas (Pest), SAST (CodeQL), escaneo de dependencias, secret scanning y análisis estático; fallo bloquea merge. _Verificación: required checks._
- **RD-037 — Builds reproducibles:** entornos de build contenedores con versiones fijadas; mismo commit ⇒ mismo artefacto. _Verificación: reproducibilidad muestreada por auditor._
- **RD-038 — Artefactos firmados e inmutables:** todo artefacto se firma y publica con hash SHA-256 en registro inmutable; sin sobrescritura. _Verificación: firma y hash verificables._
- **RD-039 — SBOM por build:** se genera SBOM CycloneDX por cada build y se adjunta al release. _Verificación: SBOM en paquete de evidencia._
- **RD-040 — Despliegues con aprobación:** QA/simulacros pueden ser automáticos; producción solo con aprobación de Informática IEM (environment protection). _Verificación: reviewers de environment._
- **RD-041 — Rollback probado:** cada release trae plan de rollback probado en QA/simulacros. _Verificación: evidencia de rollback ejecutado._
- **RD-042 — Infraestructura como código:** cambios de infraestructura por código versionado; sin cambios manuales en producción. _Verificación: revisión de IaC; auditoría de cambios._
- **RD-043 — Secretos de pipeline:** credenciales de CI/CD en GitHub Environments/secretos; nunca en logs ni en repositorio. _Verificación: secret scanning; logs sin secretos._
- **RD-044 — Sin bypass de pipeline:** omitir checks solo vía excepción aprobada y registrada (RD-008). _Verificación: bitácora de excepciones._

## F. Dependencias y cadena de suministro

- **RD-045 — Inventario de dependencias:** SBOM actualizado por release, incluyendo dependencias de desarrollo y de build. _Verificación: SBOM archivado._
- **RD-046 — Actualizaciones automatizadas:** Renovate/Dependabot para actualizaciones; mayores requieren revisión y pruebas. _Verificación: PRs de dependencias con tests verdes._
- **RD-047 — Sin CVE crítico en producción:** prohibido desplegar con vulnerabilidad crítica conocida; excepciones con mitigación y fecha tope. _Verificación: escaneo + bitácora de excepciones._
- **RD-048 — Licencias compatibles:** revisión de licencias; sin copyleft incompatible con la propiedad del IEM. _Verificación: reporte de licencias._
- **RD-049 — Pinning y hashes:** versiones y locks fijados; instalación reproducible. _Verificación: lockfiles en repo._
- **RD-050 — Artefactos verificados:** toda descarga/instalación verifica checksum o firma; prohibido instalar de fuentes no verificadas. _Verificación: política de build; revisión de scripts._

## G. Secretos y credenciales

- **RD-051 — Cero secretos en repo:** ningún secreto en código, historial o artifacts; gitleaks bloquea. _Verificación: secret scanning por PR._
- **RD-052 — Gestión centralizada:** secretos en GitHub Environments o vault institucional; acceso por ambiente. _Verificación: configuración de environments._
- **RD-053 — Credenciales individuales:** prohibidas cuentas compartidas; cada persona tiene identidad propia. _Verificación: auditoría de cuentas._
- **RD-054 — MFA obligatorio:** MFA para repo, CI/CD, ambientes y roles críticos del sistema. _Verificación: política de MFA; prueba de bloqueo sin MFA._
- **RD-055 — Rotación programada:** rotación de credenciales y claves con periodicidad definida y de inmediato ante cambio de personal. _Verificación: calendario de rotación; evidencia._
- **RD-056 — Cuentas de servicio mínimas:** claves de API/servicios con scope mínimo, expiración y responsible owner. _Verificación: inventario de claves._
- **RD-057 — Revocación inmediata:** baja de personal revoca accesos el mismo día y sesiona sesiones activas. _Verificación: procedimiento de offboarding + evidencia._

## H. Ambientes y datos

- **RD-058 — Cuatro ambientes aislados:** desarrollo (tercero), QA/aceptación (IEM), simulacros (equivalente a producción IEM) y producción (IEM), con redes y credenciales separadas. _Verificación: diagrama de ambientes; revisión de red._
- **RD-059 — Datos simulados fuera del IEM:** el entorno del tercero solo contiene datos sintéticos; prohibido cargar resultados reales, datos de operadores o listas nominales. _Verificación: auditoría de datos en entorno del tercero._
- **RD-060 — Soberanía del dato electoral:** producción en infraestructura IEM; los datos electorales y personales no salen de instalaciones del IEM. _Verificación: ubicación de producción; contrato._
- **RD-061 — Ambiente de aceptación IEM:** cada release se valida en QA IEM aislado antes de promover; evidencia archivada. _Verificación: acta de aceptación por release._
- **RD-062 — Respaldos y restauración:** respaldos automáticos, cifrados y con restauración probada; RTO/RPO `[PEND-09]`. _Verificación: evidencia de restauración._
- **RD-063 — Sin datos reales en QA/desarrollo:** datos generados por script o anonimizados; prohibido volcar producción. _Verificación: política de datos; muestreo._
- **RD-064 — Configuración por ambiente:** parámetros vía variables/config (12-factor); sin configuración embebida en código. _Verificación: revisión de config._
- **RD-065 — Segmentación de red:** CATD/CCV/CRID → producción por canales controlados; portal/API leen solo la capa de publicación. _Verificación: revisión de arquitectura de red._
- **RD-066 — Code freeze antes de jornada:** desde Gate 7 solo hotfixes controlados (RD-020) con aprobación IEM. _Verificación: fecha de freeze; bitácora de hotfixes._

## I. Seguridad de la aplicación (OWASP ASVS L2)

- **RD-067 — Autenticación robusta:** políticas de contraseña, bloqueo ante fuerza bruta, MFA en roles críticos y gestión segura de recuperación. _Verificación: pruebas ASVS V2._
- **RD-068 — Autorización por rol en servidor:** RBAC verificado en cada request; separación captura/verificación/validación/publicación. _Verificación: pruebas de autorización cruzada (ASVS V4)._
- **RD-069 — Cifrado extremo a extremo:** TLS 1.2+ con HSTS en tránsito; cifrado en reposo de BD, objetos y respaldos. _Verificación: prueba TLS; inventario de cifrado (ASVS V6/V9)._
- **RD-070 — Integridad con SHA-256:** hash por imagen de acta y por paquete publicado; verificación en publicación y descarga. _Verificación: prueba de verificación de hash (CP-10)._
- **RD-071 — Auditoría de acciones:** bitácora inmutable de quién/qué/cuándo/desde dónde sobre actas y publicación. _Verificación: prueba de inmutabilidad (RD-006)._
- **RD-072 — Prevención de inyección:** protección SQL, XSS, CSRF y command injection validada por pruebas y SAST. _Verificación: pruebas de inyección; CodeQL._
- **RD-073 — Rate limiting y anti-abuso:** límites en login, API pública y endpoints de carga; mitigación de scraping/DoS a nivel de aplicación. _Verificación: pruebas de rate limit._
- **RD-074 — Cabeceras de seguridad:** CSP, X-Content-Type-Options, Referrer-Policy, etc. configuradas y probadas. _Verificación: escaneo de cabeceras; DAST._
- **RD-075 — Control de acceso a archivos:** imágenes de actas servidas con autorización por rol y sin exposición directa del almacenamiento. _Verificación: prueba de acceso no autorizado a imagen._
- **RD-076 — Sesiones seguras:** expiración, revocación y logout effective; cookies HttpOnly/Secure/SameSite. _Verificación: pruebas ASVS V3._
- **RD-077 — Manejo de errores y monitoreo:** errores globales sin filtración, alertamiento de anomalías. _Verificación: prueba de errores; dashboard._
- **RD-078 — Parches de seguridad:** SLA de aplicación de parches: crítico ≤ 7 días, alto ≤ 30 días `[PEND-06]`. _Verificación: inventario de versiones y patches._

## J. Logging y monitoreo

- **RD-079 — Logs estructurados:** formato JSON con identificador de correlación por request/acta. _Verificación: muestra de logs._
- **RD-080 — Sin secretos ni dato innecesario en logs:** enmascarado de datos sensibles y prohibición de loguear credenciales. _Verificación: revisión de logs; DAST._
- **RD-081 — Bitácora protegida:** logs de auditoría almacenados de forma append-only e integridad verificable. _Verificación: prueba de inmutabilidad._
- **RD-082 — Monitoreo 24/7 en jornada:** métricas, alertas y dashboard de salud (disponibilidad, colas, latencia, cortes). _Verificación: simulacro de alerta; dashboard de jornada._
- **RD-083 — Sincronía temporal:** NTP en todos los componentes; timestamps confiables para trazabilidad. _Verificación: revisión de NTP._
- **RD-084 — Retención de logs:** política de retención y protección según norma institucional `[PEND]`. _Verificación: política de retención._

## K. Pruebas de seguridad

- **RD-085 — SAST por PR:** CodeQL en cada PR; hallazgos crítico/alto bloquean merge. _Verificación: reporte CodeQL por PR._
- **RD-086 — DAST periódico:** escaneo dinámico semanal en QA y por release mayor. _Verificación: reporte DAST._
- **RD-087 — Escaneo de dependencias por build:** OSV/Dependabot en cada build; CVE crítico bloquea. _Verificación: reporte de dependencias._
- **RD-088 — Pentest independiente autorizado:** en Fase 6 por auditor externo con RoE escritas y autorización del IEM; en ambiente de simulacros. _Verificación: informe de pentest; autorización escrita._
- **RD-089 — Reverificación de hallazgos:** todo hallazgo critical/high del pentest se corrige y reverifica antes de Gate 7. _Verificación: acta de reverificación._
- **RD-090 — DoD con seguridad:** ninguna historia se cierra sin pruebas funcionales y de seguridad verdes; cobertura de módulos críticos `[PEND-07]`. _Verificación: reporte de cobertura CI._

## L. Protección de datos personales

- **RD-091 — Privacy-by-design:** la privacidad se considera en diseño de cada módulo (datos, flujos, retención). _Verificación: revisión de diseño privacidad._
- **RD-092 — Minimización:** solo se recopila el dato necesario para la fin electoral; se revisa periódicamente. _Verificación: inventario de datos._
- **RD-093 — Cifrado de datos personales:** en tránsito y en reposo, incluyendo respaldos. _Verificación: inventario de cifrado._
- **RD-094 — Retención y borrado seguro:** plazos definidos por fin del proceso + plazo legal; borrado seguro verificable. _Verificación: política de retención; evidencia de borrado._
- **RD-095 — Alineación LFPDPPP/INE:** aviso de privacidad, derechos ARCO, roles responsable (IEM)/encargado (tercero). _Verificación: documentos de privacidad; contrato._
- **RD-096 — Acceso bitácorado a datos de operadores:** toda consulta de datos personales queda registrada. _Verificación: bitácora de accesos._
- **RD-097 — Brecha = incidente mayor:** filtración de datos personales se trata como S1/S2 con notificación conforme a norma `[PEND-04]`. _Verificación: procedimiento debrechas; simulacro._

## M. Gestión de incidentes

- **RD-098 — Clasificación de severidad:** severidades S1–S4 con definición y tiempos de respuesta (§11 del plan) `[PEND-05]`. _Verificación: matriz de severidades._
- **RD-099 — Notificación obligatoria:** S1 ≤ 30 min, S2 ≤ 2 h, S3 ≤ 24 h al IEM; sin encubrimiento. _Verificación: bitácora de notificaciones._
- **RD-100 — Guardia de jornada:** turnos 24/7 del 5-al 13 de junio con personal del tercero y contraparte IEM; canal y escalación definidos. _Verificación: plan de guardia (Gate 7)._
- **RD-101 — Documentación de incidentes:** cada incidente registra línea de tiempo, evidencia, causa raíz y post-mortem. _Verificación: reporte de post-mortem._
- **RD-102 — Acciones correctivas:** hallazgos y causas se rastrean a cierre con responsable y fecha; se analiza recurrencia. _Verificación: backlog de acciones._
- **RD-103 — Simulacro de incidente:** al menos un simulacro en Fase 6, incluyendo conmutación a segundo CCV y operación degradada. _Verificación: reporte de simulacro._
- **RD-104 — Transparencia con COTAPREP:** todo incidente que afecte integridad/disponibilidad de resultados se reporta al COTAPREP. _Verificación: minutas de reporte._

## N. Entrega y aceptación

- **RD-105 — Repositorio IEM como fuente de verdad:** el código se entrega al repo del IEM en cada release; el tercero no retiene copia no auditada como master. _Verificación: repo IEM actualizado por release._
- **RD-106 — Paquete de evidencia por release:** código+historial, SBOM, artefacto firmado, evidencia CI, documentación, scripts y matriz de trazabilidad. _Verificación: checklist de paquete._
- **RD-107 — Documentación viva:** documentación técnica, operativa y de usuario actualizada en cada release. _Verificación: revisión documental por gate._
- **RD-108 — Transferencia de conocimiento:** programa de sesiones, grabaciones y runbooks al IEM en Fases 5–7. _Verificación: calendario y evidencias de transferencia._
- **RD-109 — Aceptación por gate sin hallazgos abiertos:** ningún gate se aprueba con vulnerabilidades critical/high de seguridad abiertas. _Verificación: acta de gate._
- **RD-110 — Releases firmados y verificables:** todo release lleva tag firmado y hash verificable por el IEM. _Verificación: verificación de firma/hash._
- **RD-111 — Estrategia de salida:** el IEM debe poder operar y evolucionar el sistema sin dependencia permanente del tercero (documentación, runbooks, capacitación). _Verificación: evidencia de autonomía del IEM en simulacro._
- **RD-112 — Cierre de contrato:** devolución de código y datos, y certificación de borrado en entornos del tercero. _Verificación: acta de cierre y certificado de borrado._

---

### Resumen de reglas por área

| Área | Reglas | Total |
|---|---|---|
| A. Principios generales | RD-001…008 | 8 |
| B. Stack y código | RD-009…018 | 10 |
| C. Control de versiones | RD-019…028 | 10 |
| D. Revisión y auditoría | RD-029…034 | 6 |
| E. CI/CD | RD-035…044 | 10 |
| F. Dependencias | RD-045…050 | 6 |
| G. Secretos | RD-051…057 | 7 |
| H. Ambientes y datos | RD-058…066 | 9 |
| I. Seguridad de aplicación | RD-067…078 | 12 |
| J. Logging y monitoreo | RD-079…084 | 6 |
| K. Pruebas de seguridad | RD-085…090 | 6 |
| L. Datos personales | RD-091…097 | 7 |
| M. Incidentes | RD-098…104 | 7 |
| N. Entrega y aceptación | RD-105…112 | 8 |
| **Total** | | **112** |

*Las excepciones a cualquier regla requieren aprobación escrita del IEM y registro en bitácora (RD-008). Los `[PEND-xx]` se resuelven en el Gate 0.*
