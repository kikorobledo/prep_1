# Plan de implementación atómica por fases — PREP Michoacán 2026–2027

**Versión:** v1.0 · 28-dic-2026 · **Naturaleza:** documento **ejecutable** complementario a
`Plan_desarrollo_sistema_web_PREP.md` (fases, gates, CP-01…CP-12) y a
`Plan_Implementacion_Desarrollo_PREP_v1.0.md` (SDLC seguro, gates, reglas RD-001…RD-112).

**Audiencia:** agente de programación (o desarrollador) que deba **implementar el sistema fase
por fase**. Cada fase se divide en **instrucciones atómicas**: una unidad de trabajo verificable
con su acción concreta, su verificación y sus reglas aplicables.

**Estado en este repositorio:** fases 0–8 y la fase complementaria de UI **ya están implementadas**
(suite 192/192, Pint ✓, PHPStan nivel 7 con 0 errores; tag `gate7-rc1`). Este documento expresa
esa implementación como instrucciones reproducibles: un agente puede (a) re-ejecutarla en un
entorno nuevo, (b) usarla como referencia de lo que cada fase debe contener, o (c) extenderla
para incrementos futuros.

---

## 0. Cómo usar este plan

### 0.1 Formato de instrucción

Cada instrucción tiene identificador `F<fase>.<n>` y tres elementos:

- **Hacer:** acción concreta (archivos, clases, comandos, migraciones). Una instrucción = una
  unidad atómica: un solo resultado verificable. No mezclar entregables.
- **Verificar:** comando o prueba que demuestra que la instrucción se cumplió (evidencia, RD-004).
- **Reglas:** reglas RD / decisiones D / casos CP que la instrucción satisface.

Ejecutar en orden estricto dentro de cada fase y fases en orden. Una instrucción no está
terminada sin su verificación en verde.

### 0.2 DoD por fase (definition of done)

Al cerrar cualquier fase, el agente debe cumplir **todo**:

1. `./vendor/bin/pint` sin cambios pendientes (`composer lint:check` ✓).
2. PHPStan (Larastan) **nivel 7 con 0 errores** (`composer analyse` ✓). Pendiente PEND-03:
   el nivel institucional puede subir; nunca bajar de 7.
3. Suite completa verde: `composer test` (= pint:check + phpstan + phpunit).
4. Commit **conventional** por entregable (`feat(...)`, `fix(...)`, `docs(...)`, `test(...)`);
   nada de "wip" en ramas principales (RD-024/RD-025).
5. Documentación actualizada en el mismo commit o en uno `docs:` inmediato (README y/o `docs/`).
6. Datos de prueba exclusivamente sintéticos y marcados `[SIMULADO]` (RD-059/RD-063).
7. Paquete de evidencia de la fase archivado (informe en `docs/`, RD-106) cuando aplique.

### 0.3 Reglas transversales (obligatorias en TODAS las fases)

| Regla | Contenido |
|---|---|
| RD-005/068 | Mínimo privilegio y separación de funciones: captura ≠ verificación ≠ validación ≠ publicación. Denegación por defecto. |
| RD-008/009 | Toda desviación del stack ratified se documenta por escrito (`docs/DESVIACIONES_*.md`) y se traza (ej.: MySQL 8.4 en desarrollo vs PostgreSQL 16+ en producción). |
| RD-011 | Validación y normalización **siempre en servidor** con esquemas explícitos; nunca confiar en el cliente. |
| RD-013 | Solo consultas parametrizadas/Eloquent; migraciones versionadas y reversibles. |
| RD-015 | Carga de archivos: MIME real, tamaño máximo, almacenamiento fuera del webroot, SHA-256 por archivo. |
| RD-056 | Cuentas/tokens de servicio con ability + expiración + poda programada. |
| RD-059/063 | Entornos del tercero **solo datos sintéticos**; marca visible `[SIMULADO]`; guard `PREP_SIMULADO` en escrituras de simulación. |
| RD-065 | Portal y API pública leen **exclusivamente** la capa `pub` (+ catálogo de referencia `cat`); nunca `oltp`. |
| RD-070 | Hash **SHA-256** por imagen real, por archivo publicado y por paquete; encadenado en custodia. |
| RD-071/081 | Auditoría append-only inmutable (bitácora rejects UPDATE/DELETE por trigger). |
| RD-073/074/077 | Rate limiting en API/ingesta; cabeceras de seguridad globales; errores sin filtración de stack/rutas/datos. |

### 0.4 Stack y convenciones del repositorio

- **Backend:** Laravel 13 · PHP 8.3+ (objetivo institucional 8.6+) · Livewire 4 · Flux UI
  (free + Pro) · Tailwind CSS 4 · Alpine.js · Vite · Blaze (optimizador de componentes Blade).
- **BD:** MySQL 8.4 en desarrollo; meta de producción/QA PostgreSQL 16+ (DDL en `AGENTS/`;
  adaptación trazada en `docs/DESVIACIONES_MYSQL.md`).
- **Monolito modular:** `app/Modules/<Modulo>/{Models,Services,Http/Controllers,Console/Commands}`.
  Lógica de negocio en **Services**; controladores delgados; formularios Blade clásicos
  (POST/GET) en el ciclo operativo — Flux solo como capa de presentación.
- **Esquemas de BD:** `seg` (identidad/auditoría), `cat` (catálogos), `oltp` (operación),
  `pub` (publicación inmutable) + tablas de framework (`users`, `cache`, `jobs`, `passkeys`,
  `personal_access_tokens`…).
- **Calidad:** `composer test` = `pint --test` + `phpstan` + `phpunit`. PHPStan nivel 7.
- **Commits:** conventional; tag por gate (`gate7-rc1` ya existe). Git Flow clásico (RD-020).
- **Config de aplicación:** `config/prep.php` (claves: `simulado`, `seed_admin_password`,
  `catd_sede`, `imagenes_actas.mimes_permitidos`/`max_bytes`, `publicacion.disk`/`cache_ttl`/
  `programar_cortes`).

### 0.5 Mapa de módulos y esquemas

| Módulo | Responsabilidad | Esquema principal |
|---|---|---|
| `Identidad` | Usuarios, roles, permisos, MFA, sesiones | `seg_roles`, `seg_permisos`, `seg_rol_permiso`, `seg_usuario_rol`, `seg_sesiones` + `users` |
| `Auditoria` | Bitácora append-only y custodia con hash encadenado | `seg_auditoria`, `oltp_eventos_trazabilidad` |
| `Catalogos` | Elecciones, municipios, distritos, casillas, secciones, opciones, actas esperadas; importador CSV; cobertura territorial | `cat_*` (14 tablas) |
| `Actas` | Máquina de estados del acta, incidencias | `oltp_actas`, `oltp_incidencias` |
| `Imagenes` | Digitalización: subida, MIME real, SHA-256 por imagen, disk privado | `oltp_actas_imagenes` |
| `Captura` | Captura redundante ciega, comparación automática | `oltp_capturas`, `oltp_comparaciones` |
| `Validacion` | Discrepancias, tipificación, autorización excepcional | `oltp_validaciones` |
| `Publicacion` | Cortes versionados, snapshots, agregados, exportación 18.5, conciliación, cierre | `pub_*` (5 tablas) |
| `ApiPublica` | API v1 de solo lectura (cortes, resúmenes, resultados, actas, imágenes, descargas) | lee `pub` |
| `Portal` | Portal público de resultados (solo `pub` + `cat`) | lee `pub` |
| `Integraciones` | Ingesta PREP Casilla/CRID, tokens de servicio | `personal_access_tokens` |
| `Simulacion` | Simulacros sintéticos deterministas, paquete de referencia, conciliación externa CP-07, ensayo general | (usa los anteriores) |
| `Operacion` | Salud del sistema, verificación de hashes, informe de jornada | (diagnóstico) |
| `Backoffice` | Controladores + vistas del panel interno (HTTP) | (consume los anteriores) |

### 0.6 Convenciones

- ⏳ **EXT** = pendiente externo al agente (IEM/COTAPREP/auditor): no implementable en el
  repositorio; se documenta con trazabilidad, no se simula como cumplido.
- Las referencias «Verificar» citan pruebas reales del repositorio (`tests/Feature/*.php`) y
  comandos Artisan reales; si una prueba se renombrara, actualizar este documento (RD-007).
- Números verificados del estado actual: **33 tablas** (32 de dominio `seg` 6 / `cat` 14 /
  `oltp` 7 / `pub` 5 + `users`), **14 triggers**, **4 vistas**
  (`v_cobertura_territorial`, `v_municipios_sin_casillas`, `v_actas_por_publicar`,
  `v_actas_fuera_catalogo_view`), **7 roles** (`admin_sistema`, `coordinacion_operacion`,
  `coordinacion_validacion`, `capturista`, `verificador`, `validador`, `devops_sre`),
  **15 permisos**, **13 comandos Artisan** propios.

---

## Fase 0 — Descubrimiento y arranque (Gate 0)

**Objetivo:** cerrar alcance, requisitos, arquitectura, seguridad y gobernanza antes de codear.
**Gate 0:** alcance y arquitectura aprobados por DEOE / Coordinación de Informática / COTAPREP.
**Estado en repo:** entregado (`AGENTS/` + `README.md`); el agente lo reproduce o verifica.

- **F0.1 Inventario de especificación útil.** Leer a fondo los documentos de `AGENTS/` (plan
  maestro, plan de implementación, anexo RD, DER v0.1 + DDL, diagramas, glosario, matriz de
  cumplimiento) y listar en una nota interna qué requisitos exige cada uno. *Verificar:* lista
  de requisitos con fuente. *Reglas:* RD-007.
- **F0.2 Modelo de amenazas STRIDE.** Elaborar el modelo de amenazas del sistema y de la
  integración PREP Casilla/CRID (superficie: backoffice, portal, API v1, ingesta, almacenamiento
  de imágenes). *Verificar:* documento o sección en `README.md`/`docs/` con amenazas y
  mitigaciones mapeadas a RD. *Reglas:* RD-001.
- **F0.3 Baseline de seguridad.** Fijar OWASP ASVS Nivel 2 + Top 10 + NIST SSDF y mapearlos a
  reglas y pruebas (`Matriz_Cumplimiento_Seguridad_v1.0.md`). *Verificar:* matriz existente y
  enlazada. *Reglas:* RD-001, D-05.
- **F0.4 Repositorio y Git Flow.** Repo único (GitHub IEM en producción), ramas `main`/
  `develop`/`feature/*`/`release/*`/`hotfix/*`, `.gitignore` sin secretos/binarios/datos,
  Conventional Commits. *Verificar:* `git log` convencional; ausencia de secretos en árbol.
  *Reglas:* RD-019…RD-028.
- **F0.5 Política de ambientes y datos.** Definir desarrollo (solo sintéticos) / QA IEM /
  simulacros / producción (IEM, datos reales) y el flujo de promoción. *Verificar:* sección en
  `README.md` y `.env.example` coherente. *Reglas:* RD-059/060, D-03/D-04.
- **F0.6 Casos de prueba obligatorios.** Incorporar CP-01…CP-12 (plan maestro §6.2) como
  criterios de aceptación trazables. *Verificar:* tabla de CP en `docs/HALLAZGOS_ESTADO.md`.
  *Reglas:* RD-003/007.
- **F0.7 Decisiones pendientes `[PEND-xx]`.** Listar y escalar a Gate 0 (nivel PHPStan, plazos
  de notificación, SLA, RTO/RPO, freeze exacto…). *Verificar:* tabla PEND en el plan
  de implementación. ⏳ **EXT:** ratificación IEM.

**DoD Fase 0:** documentos de `AGENTS/` completos y coherentes; gates y fases del plan maestro
reflejados en el README; CP-01…12 documentados.

---

## Fase 1 — Base técnica y catálogos (Gate 1)

**Objetivo:** proyecto base, identidad/RBAC/MFA, modelo de datos completo con inmutabilidad,
catálogos con importador y cobertura territorial, CI.
**Gate 1:** catálogos y carga simulada funcionando; UI validada.
**Estado en repo:** implementado (commits de Fase 1; pruebas `ImportarCatalogosTest`,
`CoberturaServiceTest`, `AuditoriaInmutableTest`, `BackofficeAccesoTest`).

- **F1.1 Esqueleto Laravel.** Crear proyecto con el starter kit Livewire (Laravel 13, Livewire 4,
  Flux free + Pro, Tailwind 4, Vite, Blaze); fijar dependencias con `composer.lock`/
  `package-lock.json`; `.env.example` completo (DB, `PREP_SIMULADO=true`, `PREP_PROGRAMAR_CORTES=
  false`, disk privado). *Verificar:* `composer test` verde sobre esqueleto; `php artisan about`.
  *Reglas:* RD-009/017.
- **F1.2 Migración `seg_*`.** Crear `create_seg_tables`: `seg_roles`, `seg_permisos`,
  `seg_rol_permiso`, `seg_usuario_rol`, `seg_sesiones`, `seg_auditoria` (append-only) con UK,
  FK y comentarios. *Verificar:* `php artisan migrate` limpio; `php artisan migrate:rollback`
  reversible. *Reglas:* RD-013, DER.
- **F1.3 Migraciones `cat_*`, `oltp_*`, `pub_*`.** Crear las tablas de dominio según DER v0.1
  (14 `cat_*`, 7 `oltp_*`, 5 `pub_*`); checks y precisiones (p. ej. `hash` CHAR(64) hex).
  *Verificar:* migración limpia; conteo de tablas. *Reglas:* DER, RD-070.
- **F1.4 Migración de restricciones.** `create_constraints_triggers_views`: **14 triggers**
  (inmutabilidad de `pub_*`/`seg_auditoria`, ceguedad de captura, controles de estado) y
  **4 vistas** (`v_cobertura_territorial`, `v_municipios_sin_casillas`, `v_actas_por_publicar`,
  `v_actas_fuera_catalogo_view`); adaptar DDL PostgreSQL→MySQL documentando cada desviación.
  *Verificar:* `sistema:salud` reporta 14 triggers / 4 vistas; `docs/DESVIACIONES_MYSQL.md`.
  *Reglas:* RD-008/009, RD-006, RD-071.
- **F1.5 Identidad + MFA.** Fortify con login, verificación de correo, confirmación de
  contraseña, 2FA (TOTP) y passkeys; columnas `two_factor_*` en `users`; middleware `mfa`
  que exige `two_factor_confirmed_at` para roles críticos. *Verificar:*
  `Feature/Auth/*` y `TwoFactorChallengeTest` verdes; `BackofficeAccesoTest` (redirección a
  2FA). *Reglas:* RD-054/067, ASVS L2.
- **F1.6 RBAC.** Modelos `Rol`/`Permiso`/pivots; `Usuario::tienePermiso()`/`tieneRol()`;
  `RolesPermisosSeeder` (7 roles, 15 permisos, `admin_sistema` con todos); trait
  `AutorizaPermisos` con denegación por defecto (`abort(403)`). *Verificar:*
  `BackofficeAccesoTest`; semilla idempotente. *Reglas:* RD-005/068.
- **F1.7 Bitácora + custodia.** Servicio de auditoría append-only (`seg_auditoria`) y eventos
  de custodia (`oltp_eventos_trazabilidad`) con **hash encadenado SHA-256** (hash del evento
  = f(hash anterior + datos)). Trigger que rechaza UPDATE/DELETE sobre la bitácora.
  *Verificar:* `AuditoriaInmutableTest` (escritura ok; UPDATE/DELETE rechazados).
  *Reglas:* RD-006/070/071.
- **F1.8 Importador de catálogos.** Comando `catalog:import {tipo} {archivo}` con validación
  servidor (RD-011), UK por número oficial, reporte de filas rechazadas y carga transaccional.
  *Verificar:* `ImportarCatalogosTest` (importación, duplicados UK, filas inválidas).
  *Reglas:* RD-011/013.
- **F1.9 Cobertura territorial.** `CoberturaService`: todo municipio del catálogo debe tener
  casillas; gate previo a publicación; vistas `v_cobertura_territorial`/
  `v_municipios_sin_casillas`; caso CHERÁN (ID 24, 113 vs 112) con resolución conservadora y
  ABIERTO-01 trazado. *Verificar:* `CoberturaServiceTest`. *Reglas:* H-02/DB-01, D-09, CP-02.
- **F1.10 Seeders sintéticos.** `CatalogosMaestrosSeeder` (elecciones GUB/DIP/AYU, municipios,
  distritos, casillas demo con/sin sección, opciones) y `DemoOperativaSeeder` (actas esperadas
  `SIM-*`); todo dato de prueba lleva prefijo/marca `[SIMULADO]`. *Verificar:* seeders limpios
  en BD vacía; ausencia de datos reales. *Reglas:* RD-059/063.
- **F1.11 CI.** `.github/workflows/`: pruebas (PHPUnit), SAST (CodeQL), escaneo de dependencias
  y secret scanning por PR; checks obligatorios. *Verificar:* workflows presentes;
  `composer test` local reproduce el gate. *Reglas:* RD-027/036, RD-038…050.
- **F1.12 Análisis estático.** Pint (PSR-12/Laravel) + Larastan/PHPStan **nivel 7** en
  `composer.json` (`test`, `lint:check`, `analyse`). *Verificar:* 0 errores sobre el esqueleto.
  *Reglas:* RD-010, PEND-03.
- **F1.13 Shell del backoffice.** Layout Flux (`x-layouts::app` → `flux:sidebar` + `flux:main`),
  navegación por permisos, dashboard base, página `/backoffice/dashboard`. *Verificar:*
  `DashboardTest`; rutas auth+mfa+permiso. *Reglas:* RD-005; ver fase UI para convenciones.

**DoD Fase 1:** 33 tablas + 14 triggers + 4 vistas verificables; catálogos importables; RBAC
operativo con MFA; CI y calidad en verde; evidencia: `docs/INFORME_PRUEBAS_FASE5.md` no aplica
aún — registrar entregables de gate en el README.

---

## Fase 2 — Núcleo operativo PREP (Gate 2)

**Objetivo:** flujo completo acopio → digitalización → captura redundante ciega → verificación →
validación → incidencias, con máquina de estados y auditoría.
**Gate 2:** flujo de captura redundante demostrable end-to-end con datos simulados.
**Estado en repo:** implementado (`MaquinaEstadosActaTest`, `RecepcionAcopioTest`,
`ImagenServiceTest`, `CapturaRedundanteTest`, `FlujoCapturaRedundanteTest`,
`ContabilizacionValidacionTest`, `RpSoloCasillasEspecialesTest`, `BackofficeNucleoTest`).

- **F2.1 Máquina de estados del acta.** Constantes y transiciones en `Acta`
  (`esperada → acopiada → digitalizada → capturada_1/2/3 → verificada → en_validacion →
  contabilizada | no_contabilizada | fuera_catalogo | inconsistencia → publicada → empaquetada →
  archivada`); servicio `ActaService` que **solo** transiciona por la máquina (valida origen de
  transición y permisos del actor); registro en bitácora de cada transición. *Verificar:*
  `MaquinaEstadosActaTest` (transiciones válidas/inválidas). *Reglas:* plan §4.4, RD-006.
- **F2.2 Recepción/acopio CATD.** `AcopioService` + controlador: dos modos — acta del catálogo
  (`acta_esperada_id`) y **fuera de catálogo** (modo + ubicación descriptiva, D-03/CP-08);
  registra fecha/hora y evento en `oltp_eventos_trazabilidad` (Bitácora de Acopio); actualiza
  estado `acopiada`/`fuera_catalogo`. *Verificar:* `RecepcionAcopioTest` (ambos modos, fuera de
  catálogo sin casilla). *Reglas:* CP-08, D-03, RD-011.
- **F2.3 Imágenes con hash.** `ImagenService` + subida multipart: MIME real (no extensión),
  `max_bytes`, disk **privado fuera del webroot** (`config('prep.imagenes_actas')`), **SHA-256
  por imagen real** (`oltp_actas_imagenes.hash_sha256`, check hex 64), versión y marca
  `es_principal`; visualización autenticada por controlador (nunca URL directa al disk).
  *Verificar:* `ImagenServiceTest` (subida ok, MIME falso rechazado, hash verificable).
  *Reglas:* RD-015/070, DB-05.
- **F2.4 Captura redundante ciega.** Cola de actas capturables; formulario de votos por opción +
  no registradas + nulos; **intentos 2 y 3 ciegos** (el formulario nunca muestra capturas
  previas; el capturista no puede repetir al del intento anterior — validación en servidor **y**
  trigger en BD como última línea, CP-09/PTO); enmascarado de datos de votos para quien no tiene
  permiso de verlos (PTO). *Verificar:* `CapturaRedundanteTest` + trigger de ceguedad.
  *Reglas:* CP-09, RD-005/011.
- **F2.5 Comparación automática.** Al enviar captura, `ComparacionService` compara con la
  anterior (clave = opción), crea `oltp_comparaciones` (`iguales`, `detalles.diferencias[]`
  campo/captura_a/captura_b) y dispara el evento de auditoría; igualdad → contabilización
  automática; discrepancia → tercera captura o validación. *Verificar:*
  `FlujoCapturaRedundanteTest` (iguales concluyen; discrepancia va a tercera; 2ª=3ª concluye).
  *Reglas:* CP-09.
- **F2.6 Contabilización automática.** Regla de oro `CONTABILIZADA=1`: actas que exceden lista
  nominal, totalmente ilegibles o con incidencia no regular se capturan y publican pero **no
  suman** (`no_contabilizada` + motivo); el resto se contabiliza. *Verificar:*
  `ContabilizacionValidacionTest`. *Reglas:* CP-08.
- **F2.7 Validación de discrepancias.** Cola de actas `en_validacion`; cotejo con imagen
  (SHA-256); tipificación; decisión contabilizada/no contabilizada; **autorización excepcional**
  (`validacion.autorizar`, Coordinación de Validación) cuando hubo discrepancia; la validación
  **nunca altera el contenido del acta** (CP-08). *Verificar:*
  `ContabilizacionValidacionTest` (rutas de autorización). *Reglas:* CP-08, RD-005.
- **F2.8 RP solo en casillas especiales.** Regla: opciones de representación proporcional solo
  para actas de casillas especiales (tipos/modalidades del catálogo). *Verificar:*
  `RpSoloCasillasEspecialesTest`. *Reglas:* plan §2.2, CP-04.
- **F2.9 Incidencias.** Reporte (tipo + descripción + acta opcional) y resolución con bitácora;
  permisos `actas.consultar` (reporte) y `acopio.ejecutar` (resolver). *Verificar:*
  `BackofficeNucleoTest`. *Reglas:* RD-006, plan §2.2.
- **F2.10 Pantallas del núcleo.** Vistas backoffice: actas (índice con filtros + detalle con
  identificación, cotejo, imágenes, capturas, comparaciones, custodia, incidencias), acopio,
  captura (cola + formulario), validación (cola + detalle), incidencias; cada acción gateada por
  permiso. *Verificar:* `BackofficeNucleoTest` (403 por permiso, flujos completos).
  *Reglas:* RD-005; ver fase UI para componentes.
- **F2.11 Verificación de correspondencia.** Permiso `verificacion.ejecutar`: cotejo datos/imagen
  (`cotejada` SÍ/NO en el acta) con evento de custodia. *Verificar:* `BackofficeNucleoTest`.
  *Reglas:* RD-005 (verificación ≠ captura).

**DoD Fase 2:** E2E con datos simulados: recibir acta → imagen → 3 capturas (ciegas) →
comparación → contabilización/validación → incidencia; todo auditado y con hashes.

---

## Fase 3 — Pipeline de publicación (Gate 3)

**Objetivo:** cortes versionados inmutables, agregados con regla CONTABILIZADA=1, paquete
Formato 18.5 con hashes, conciliación interna y API pública de solo lectura.
**Gate 3:** paquete 18.5 generado y conciliado (interna; CSV del prototipo ⏳ EXT).
**Estado en repo:** implementado (`PublicacionCorteTest`, `SnapshotInmutableTest`,
`Exportacion185Test`, `ConciliacionTest`, `ApiPublicaTest`, `BackofficePublicacionTest`).

- **F3.1 Tablas `pub_*` + inmutabilidad.** `pub_cortes_publicacion`, `pub_actas_publicadas`
  (snapshot JSON congelado + `hash_snapshot`), `pub_resumenes_corte`, `pub_resultados_agregados`
  (con `tipo_control` y MR/RP explícitos, D-05), `pub_archivos_publicados` (hash SHA-256 por
  archivo); triggers que rechazan UPDATE/DELETE tras publicar. *Verificar:*
  `SnapshotInmutableTest` (modelo + trigger). *Reglas:* CP-10, RD-070/071.
- **F3.2 Porcentajes truncados.** `Support\Porcentajes::porcentajeTruncado` con aritmética
  entera (`intdiv`), 4 decimales, **nunca redondeo**; participación sobre lista nominal de
  contabilizadas. *Verificar:* prueba distinguible (55/445 → 12.3595, no 12.3596).
  *Reglas:* CP-06, H-06, ABIERTO-03.
- **F3.3 Generación de corte.** `PublicacionService::generarCorte`: snapshot por acta
  publicable, agregados por nivel (entidad/distrito/municipio) solo con `CONTABILIZADA=1`, MR y
  RP separados sin duplicación (D-05), filas de control (no registradas/nulos/total), **gate de
  cobertura** (D-09) y de actas contabilizables; número/etiqueta de corte versionados;
  publicación = nuevo corte (corrección → corte nuevo, CP-10). *Verificar:*
  `PublicacionCorteTest` (MR/RP diputaciones, truncamiento, cobertura). *Reglas:* CP-04/06/08/10.
- **F3.4 Exportación Formato 18.5.** Generador ZIP con nomenclatura oficial: actas publicadas en
  CSV (UTF-8/BOM), catálogo de candidaturas, `LEEME.txt` con reglas de agregación; **SHA-256 por
  archivo y del paquete**; almacenamiento en disk privado. *Verificar:* `Exportacion185Test`
  (estructura, nombres, hashes). *Reglas:* CP-11, ABIERTO-06 (estructura provisional hasta
  ratificar contra anexo oficial del RE).
- **F3.5 Conciliación interna.** `ConciliacionService` + comando `prep:conciliar`: totales de
  actas vs resumen del corte vs agregados; filas de control; resultado versionado y auditado.
  *Verificar:* `ConciliacionTest`. *Reglas:* CP-07 (parte interna).
- **F3.6 Comandos y scheduler.** `prep:corte {--eleccion|--todos}` y `prep:conciliar`;
  scheduler en `routes/console.php`: cortes cada 20 min (`*/20 * * * *`, ≥3/hora PTO) solo si
  `PREP_PROGRAMAR_CORTES=true`; poda semanal de tokens; verificación mensual de hashes.
  *Verificar:* comandos ejecutables; guard de scheduling. *Reglas:* PTO, RD-056.
- **F3.7 API pública v1.** Rutas de solo lectura bajo `/api/v1`: `elecciones`,
  `elecciones/{clave}/cortes`, `.../cortes/{corte}/resumen`, `.../resultados`,
  `.../actas/{claveActa}`, `.../actas/{claveActa}/imagen`, `.../descargas`, `descargas/{archivo}`;
  lectura exclusiva de `pub` (RD-065); imágenes servidas con verificación de hash contra el
  snapshot. *Verificar:* `ApiPublicaTest`. *Reglas:* RD-065/070.
- **F3.8 Pantalla de publicación.** Vista backoffice: generación de corte (permiso
  `publicacion.ejecutar`), lista de cortes por elección con estado/resumen/hash, descarga de
  archivos, conciliación; banner `[SIMULADO]`. *Verificar:* `BackofficePublicacionTest`.
  *Reglas:* RD-005.
- **F3.9 Cierre de publicación (preparación Fase 8).** Dejar diseñada la transición de corte a
  `cerrado` y la auditoría `publicacion.cierre` (se implementa en F8.1). *Verificar:* diseño
  trazado. *Reglas:* CP-10.

**DoD Fase 3:** corte generado desde cero con datos simulados; paquete 18.5 descargable con
hashes verificables (`sha256sum`); conciliación interna en verde; API leyendo solo `pub`.

---

## Fase 4 — Portal público (Gate 4)

**Objetivo:** portal conforme al Manual PREP 2027 y plantillas INE: consultas por elección,
actas ("Tu Sección"), cortes, guía, descargas; accesibilidad WCAG 2.2 AA.
**Gate 4:** portal navegable con datos simulados y criterios de auditoría cubiertos.
**Estado en repo:** implementado (`PortalTest` con aserción de query-log).

- **F4.1 `PortalService` (solo `pub`).** Servicio de lectura exclusivo de `pub` (+ `cat` para
  claves/nombres): `eleccion()`, `portada()`, resultados agregados por nivel, actas publicadas,
  cortes, archivos. **Nunca consulta `oltp`.** *Verificar:* `PortalTest` con aserción de
  query-log (cero consultas a tablas `oltp_*`). *Reglas:* RD-065, D-10.
- **F4.2 Rutas y páginas públicas.** `/portal` (inicio por elección con último corte),
  `/portal/elecciones/{clave}/resultados` (filtros de corte/nivel/distrito/municipio por URL
  compartible), `/portal/elecciones/{clave}/actas` (búsqueda por casilla/acta — "Tu Sección"),
  `/portal/elecciones/{clave}/actas/{claveActa}` (snapshot congelado + imagen), `.../cortes`
  (historial con hashes) y `/portal/guia` (lectura + descargas + verificación de hash + API).
  *Verificar:* `PortalTest`. *Reglas:* plan §2.1, Manual PREP 2027.
- **F4.3 Shell del portal.** Layout propio (no el sidebar autenticado): banner `[SIMULADO]`
  global con `role="note"`, toggle claro/oscuro sin FOUC (localStorage + `prefers-color-scheme`),
  skip-link, HTML semántico (`header`/`nav`/`main`/`footer`), meta description. *Verificar:*
  revisión manual + `PortalTest`. *Reglas:* WCAG 2.2 AA, H-03/05/07.
- **F4.4 Accesibilidad de datos.** Tablas con `caption` (sr-only) y `th scope`; jerarquía de
  headings (`level`); porcentajes mostrados truncados a 4 decimales con nota; MR/RP etiquetados
  sin ambigüedad (distrito MR / entidad MR+RP en diputaciones). *Verificar:* `PortalTest`
  (etiquetas MR/RP) + revisión axe manual. *Reglas:* CP-04/06, H-04.
- **F4.5 Caché de consultas.** `Cache::remember` con TTL `config('prep.publicacion.cache_ttl')`
  para elecciones/portada/resultados; **whitelist `serializable_classes` en `config/cache.php`**
  con solo las clases cacheadas (modelos `pub`/`cat` + colecciones + Carbon) — ver F9.6 y
  apéndice D. *Verificar:* segunda petición 200 (acierto de caché); `CacheSerializationTest`.
  *Reglas:* RD-065; seguridad de deserialización.
- **F4.6 Visor de actas e imagen.** Detalle del acta desde el **snapshot** (no desde `oltp`):
  datos congelados, votos por opción, integridad (hash snapshot + hash imagen) e imagen servida
  por la API pública con verificación de hash. *Verificar:* `PortalTest` (detalle + imagen).
  *Reglas:* CP-10, RD-070.
- **F4.7 Descargas públicas.** Enlaces de descargas del corte (ZIP/CSV/LEEME) con hash publicado
  y guía de verificación (`sha256sum` / `CertUtil`). *Verificar:* `PortalTest` (enlaces + API
  descargas). *Reglas:* CP-11.
- **F4.8 Datos de portada.** Resumen por elección: último corte, actas contabilizadas,
  participación, hash del paquete; elecciones sin corte muestran estado "sin cortes publicados".
  *Verificar:* `PortalTest`. *Reglas:* CP-01/03.

**DoD Fase 4:** portal navegable end-to-end con datos `[SIMULADO]`; cero consultas `oltp`;
accesibilidad y MR/RP cubiertos; CP-01…04/06/08/10 visibles.

---

## Fase 5 — Integración y pruebas de seguridad (Gate 5)

**Objetivo:** integrar PREP Casilla/CRID (solo integración, D-09), pruebas E2E y baseline de
seguridad; cerrar hallazgos de seguridad del repo.
**Gate 5:** pruebas funcionales, carga y seguridad aprobadas; hallazgos críticos cerrados.
**Estado en repo:** implementado (`IngestaTest`, `SeguridadTest`, `FlujoEndToEndTest`);
ejecución k6/pentest ⏳ EXT.

- **F5.1 Ingesta PREP Casilla/CRID.** Endpoints bajo `/api/v1/ingesta` (prefix `ingesta`):
  recepción de metadatos/actas con token de servicio, validación estricta de esquema (RD-011),
  idempotencia y registro en bitácora; la app INE queda fuera de desarrollo (D-09). *Verificar:*
  `IngestaTest` (200 con token válido; 401/403 con token inválido/expirado/ability incorrecto).
  *Reglas:* D-09, RD-011/056.
- **F5.2 Tokens de servicio.** Comando `prep:token-servicio`: ability + expiración, almacenamiento
  hasheado, **poda programada** semanal; rotación documentada en RUNBOOK. *Verificar:*
  `IngestaTest` (expiración/revocación). *Reglas:* RD-056.
- **F5.3 Cabeceras y rate limiting.** Middleware global `SecurityHeaders` (RD-074); limiters
  `api` y `ingesta` (RD-073); CSRF y escaping verificados. *Verificar:* `SeguridadTest`
  (cabeceras presentes; 429 bajo límite). *Reglas:* RD-014/073/074.
- **F5.4 Errores sin filtración.** Manejo global: producción sin stack traces; páginas de error
  seguras; logs sin secretos. *Verificar:* `SeguridadTest` (manipulación de error no filtra).
  *Reglas:* RD-016/077.
- **F5.5 Prueba E2E funcional.** `FlujoEndToEndTest`: acopio → imagen → capturas → comparación →
  validación → corte → conciliación → portal/API reflejan el dato; verificación de hashes de
  extremo a extremo. *Verificar:* prueba verde. *Reglas:* RD-003/007.
- **F5.6 Pruebas de carga (script).** `tests/load/jornada.k6.js`: escenario de jornada
  (capturistas concurrentes, cortes cada 20 min, picos de consulta pública). *Verificar:* script
  presente y documentado. ⏳ **EXT:** ejecución en ambiente QA IEM (RD-088).
- **F5.7 Trazabilidad de hallazgos.** `docs/HALLAZGOS_ESTADO.md`: estado H-01…H-10 y
  DB-01…DB-06 con evidencia; `docs/INFORME_PRUEBAS_FASE5.md` (mapeo al Gate 5). *Verificar:*
  documento presente y enlazado. *Reglas:* RD-003/004.
- **F5.8 DAST semanal (procedimiento).** Definir Cadencia: DAST semanal + por release mayor,
  escaneo de dependencias por build. *Verificar:* sección en plan/RUNBOOK. ⏳ **EXT:** ejecución
  con herramienta institucional.

**DoD Fase 5:** E2E verde; baseline de seguridad probado; hallazgos H/DB con estado y evidencia;
script de carga listo (ejecución externa trazada).

---

## Fase 6 — Simulacros y operación (Gate 6)

**Objetivo:** simulacros sintéticos deterministas con conciliación externa CP-07, monitoreo de
salud, verificación de hashes y runbooks.
**Gate 6:** simulacros exitosos y runbooks aprobados.
**Estado en repo:** implementado (`SimulacionTest`, `SaludTest`; `docs/RUNBOOK.md`,
`docs/INFORME_PRUEBAS_FASE6.md`); pentest ⏳ EXT.

- **F6.1 Generador sintético determinista.** `SimulacionService::generar()`: genera actas
  esperadas/capturas/publicables **deterministas** (semilla fija) marcadas `[SIMULADO]`
  (RD-059/063/RD-003); **guard `PREP_SIMULADO=true` en todo método de escritura** (aborta si no).
  *Verificar:* `SimulacionTest` (determinismo, marcas, guard). *Reglas:* RD-059/063.
- **F6.2 Paquete de referencia.** Genera ZIP de referencia (ACTAS.csv + LEEME.txt, estructura
  18.5 provisional ABIERTO-06) para conciliación externa. *Verificar:* `SimulacionTest`.
  *Reglas:* CP-07/11.
- **F6.3 Carga de paquetes.** `simulacion:cargar`: carga paquetes propios de forma **idempotente
  por `clave_acta`**; casillas contra catálogo; sin casilla ⇒ fuera de catálogo (D-03/CP-08);
  corrección del bug histórico de `leerCsv` (omitía la primera fila de datos; `str_getcsv` con
  escape explícito). *Verificar:* `SimulacionTest` (idempotencia, fuera de catálogo).
  *Reglas:* CP-07/08.
- **F6.4 Conciliación externa CP-07.** `simulacion:conciliar`: resumen + filas de control de
  agregados vs CSV de referencia (paquete propio o CSV del expediente cuando exista ⏳ EXT).
  *Verificar:* `SimulacionTest` (conciliación en verde; diferencia detectada). *Reglas:* CP-07.
- **F6.5 Comandos de simulacro.** `simulacion:generar`, `simulacion:corte`, `simulacion:conciliar`,
  `simulacion:cargar` con opciones y códigos de salida documentados. *Verificar:* ayuda
  `--help`; ejecución completa en BD de desarrollo.
- **F6.6 Salud del sistema.** `SaludService::diagnostico()`: BD, migraciones pendientes,
  inmutabilidad (conteo real de triggers/vistas), disk privado, caché, cola, tokens, muestra de
  integridad SHA-256 y último corte por elección; comando `sistema:salud {--json}` con códigos
  0 ok / 1 degradado / 2 crítico para monitoreo externo. *Verificar:* `SaludTest`; exit codes.
  *Reglas:* RD-003, plan §4.11.
- **F6.7 Verificación de hashes.** `prep:verificar-hashes {--muestra}`: recalcula hashes de
  imágenes/archivos/corte y **detecta corrupción** (reporta y sale distinto de cero).
  *Verificar:* `SaludTest` (detección con dato alterado). *Reglas:* RD-070.
- **F6.8 Dashboard de jornada + RUNBOOK.** `/backoffice/salud` (permiso `operacion.monitoreo`)
  con los mismos checks; `docs/RUNBOOK.md` (salud, jornada, respaldo + **restauración
  verificada**, rotación de tokens, incidentes comunes, simulacros, pendientes IEM);
  `docs/INFORME_PRUEBAS_FASE6.md`. ⏳ **EXT:** pentest autorizado independiente (RD-088), k6 en
  QA IEM, UAT COTAPREP, simulacro de incidente (RD-103).

**DoD Fase 6:** ciclo de simulacro completo reproducible (`simulacion:generar → corte → cargar →
conciliar`); salud y hashes verificables; runbook aprobado internamente; externos trazados.

---

## Fase 7 — Estabilización y salida a producción (Gate 7)

**Objetivo:** congelamiento, réplica de producción, ensayo general y checklist go/no-go.
**Gate 7:** go/no-go para producción.
**Estado en repo:** implementado (tag `gate7-rc1`; `docs/CHECKLIST_GO_NOGO.md`,
`docs/PLAN_GUARDIA.md`, `docs/CONGELAMIENTO.md`).

- **F7.1 Ensayo general.** Comando `prep:ensayo-general` (módulo Simulación): 7 pasos
  (migraciones, seed/simulacro, corte, conciliación, portal, API, hashes) con veredicto y exit
  0/1; documentar repetición en réplica D-1. *Verificar:* ejecución exit 0 en BD limpia.
  *Reglas:* RD-003, plan §4.1.
- **F7.2 Checklist go/no-go.** `docs/CHECKLIST_GO_NOGO.md`: gates 0–6, calidad (conteo de suite
  **vigente**), seguridad, datos, operación, dependencias externas; reglas GO/GO condicionado/
  NO-GO; bloque de firmas. *Verificar:* documento completo y actualizado.
- **F7.3 Plan de guardia.** `docs/PLAN_GUARDIA.md`: turnos 24/7 (5–13 jun), escalado
  matricial, canales, runbooks por falla. ⏳ **EXT:** nombres/contactos IEM.
- **F7.4 Congelamiento.** `docs/CONGELAMIENTO.md`: congelamiento de código (tag + hash),
  datos/catálogos (registros SHA-256, correcciones versionadas), **configuración de producción**
  (`APP_DEBUG=false`, `PREP_SIMULADO=false`, `PREP_PROGRAMAR_CORTES`, `PREP_PUBLICACION_DISK`,
  `CACHE_STORE` + **whitelist `serializable_classes` obligatoria**), réplica y verificación con
  **doble petición** portal/API (miss→hit), rollback.
- **F7.5 Correcciones estáticas.** Tipado honesto en comandos (`$this->input->getOption()` en
  lugar de `option()` — unión de tipos en PHPStan nivel 7); cero errores de análisis.
  *Verificar:* `composer analyse`. *Reglas:* RD-010.
- **F7.6 Tag de release.** Tag anotado del candidato (`gate7-rc1` ya existe); paquete de
  evidencia del gate (RD-106). ⏳ **EXT:** réplica D-1/D-2 en infraestructura IEM.

**DoD Fase 7:** ensayo general en verde; checklist, guardia y congelamiento documentados; tag
de release; pendientes externos trazados con responsable.

---

## Fase 8 — Operación de jornada y cierre

**Objetivo:** operación del día 6-jun-2027, cierre formal de publicación y pre-informe de
jornada (insumo del post-mortem).
**Gate:** cierre (sin gate numérico; aceptación IEM).
**Estado en repo:** implementado (`CierrePublicacionTest`; `prep:cierre`, `prep:informe-jornada`).

- **F8.1 Cierre de publicación.** `PublicacionService::cerrarPublicacion($eleccion)` /
  `estaCerrada($eleccion)`: conciliación previa obligatoria, hashes del paquete final,
  transición del corte vigente a `cerrado` (historial versionado), registro de auditoría
  `publicacion.cierre`; **guard `exigirPublicacionAbierta()`**: tras el cierre, `prep:corte`
  rechaza cortes nuevos para esa elección (la reapertura requiere acuerdo del Consejo General y
  queda fuera del sistema). *Verificar:* `CierrePublicacionTest`. *Reglas:* CP-10, plan §3.3.
- **F8.2 Comando de cierre.** `prep:cierre {--eleccion}` con verificaciones y mensajes claros.
  *Verificar:* ejecución en BD de desarrollo con corte publicado.
- **F8.3 Pre-informe de jornada.** `prep:informe-jornada`: métricas operativas (actas por
  estado, cortes, hashes verificados, incidencias, tiempos) como insumo del post-mortem.
  *Verificar:* salida legible; métricas concuerdan con BD. *Reglas:* RD-101/102.
- **F8.4 Centro de monitoreo.** Operación con `sistema:salud` + `/backoffice/salud` + scheduler
  de cortes; procedimiento de incidentes del RUNBOOK §7. ⏳ **EXT:** jornada real, guardia IEM.
- **F8.5 Post-mortem.** Tras la jornada: post-mortem final con acciones correctivas trazadas
  (RD-101/102). ⏳ **EXT:** ejecución real (jornada 6-jun-2027).
- **F8.6 Empaquetado final.** Archiving del paquete final con hashes + evidencia del gate de
  cierre (RD-106). ⏳ **EXT:** en infraestructura IEM.

**DoD Fase 8:** cierre reproducible y auditado; informe generado; pendientes de jornada real
trazados.

---

## Fase complementaria — Interfaz de usuario (Flux UI free + Pro)

**Objetivo:** migrar **toda** la aplicación a componentes Flux UI (free + Pro), conservando
funcionalidad, permisos y accesibilidad.
**Estado en repo:** implementado (commits `dac9cab` setup, `7871caf` fix caché, `34bd6ba` UI;
suite 192/192).

- **F9.1 Dependencias Pro.** Require `livewire/flux-pro` en `composer.json`; limpiar artefactos
  del generador (marcadores `@chisel-*`, `chisel.php`, `InstallFeaturesCommand`, hook
  `install:features`) sin pérdida funcional. *Verificar:* suite verde tras la limpieza.
  *Reglas:* RD-017.
- **F9.2 Navegación por permisos.** Sidebar Flux con grupos **Operación PREP / Publicación /
  Público**; cada ítem gateado con `tienePermiso()`; reemplazar enlaces del starter kit por
  rutas PREP (Actas, Incidencias, Acopio, Captura, Validación, Publicación, Cobertura, Salud,
  Portal). *Verificar:* ítems visibles según rol; rutas 200. *Reglas:* RD-005.
- **F9.3 Partiales compartidos.** `backoffice/partials/flash` (callouts de éxito/error/errores
  de validación) y `backoffice/partials/estado-acta` (badge con color por estado de la máquina
  de estados). *Verificar:* render en vistas que los incluyen.
- **F9.4 Migración del backoffice.** Convertir las 12 vistas a componentes Flux free:
  `card`, `heading`/`subheading`, `text`, `badge`, `callout` (flash + `[SIMULADO]`), `button`
  (variantes primary/outline/danger), `input`, `select` (renderiza `<select>` nativo —
  compatible con formularios POST/GET clásicos), `textarea`, `radio.group` (Alpine `x-model`),
  `table` (+`columns`/`rows`/`cell`), `pagination`, `link`; **Pro:** `flux:timeline` para la
  cadena de custodia. Conservar `name` de campos, gates de permiso y comportamientos (ceguera
  CP-09, gates D-09/CP-08/CP-10). *Verificar:* suite verde + barrido HTTP 200.
- **F9.5 Migración del portal.** Solo componentes de **display** (el portal no carga
  `@fluxScripts`): `heading` con `level`, `card`, `badge`, `button`, `link`, `table`, `text`,
  `pagination`; preservar shell público, banner `[SIMULADO]`, toggle de tema y accesibilidad
  (`caption`, `th scope` — usar `<th>` crudo con clases de celda dentro de `flux:table.row`
  cuando se necesite `scope="row"`). *Verificar:* `PortalTest` + páginas 200.
- **F9.6 Fix de caché `serializable_classes`.** El default seguro de Laravel 13
  (`false`, anti gadget-chain) hace que el store `database`/`redis` devuelva
  `__PHP_Incomplete_Class` en **cada acierto de caché** (portal/API 500 desde la 2ª petición;
  phpunit usa store `array` y no lo detecta). Configurar whitelist **explícita** (solo modelos
  cacheados: `Eleccion`, `CortePublicacion`, `ResumenCorte`, `ResultadoAgregado`, `OpcionVoto`,
  `DistritoLocal`, `Municipio` + `Collection` Support/Eloquent + Carbon) — **nunca `false` ni
  `true`**. *Verificar:* `CacheSerializationTest` (4 casos: modelo real, colección con fechas,
  colección Eloquent, rechazo de clase fuera de whitelist); doble petición 200 en portal/API.
  *Reglas:* RD-077 (seguridad de deserialización).
- **F9.7 Iconos válidos.** Usar únicamente iconos existentes en
  `vendor/livewire/flux/stubs/resources/views/flux/icon/` (subset de Heroicons). Conocidos
  inexistentes: `clipboard-check` → usar `clipboard-document-check`; `heart-pulse` → usar
  `shield-check`. *Verificar:* render sin "Flux component [icon.X] does not exist".
- **F9.8 Documentación UI.** README §Interfaz de usuario (componentes por superficie,
  convenciones, candidatos Pro: `chart`, `date-picker`, `kanban`, `command`); fila
  `CACHE_STORE` en CONGELAMIENTO; incidente de caché en RUNBOOK §7; estado en
  HALLAZGOS/CHECKLIST.

**DoD Fase UI:** todas las rutas 200 (backoffice autenticado + portal público + API); suite
verde; cero componentes Livewire-state en páginas de controlador salvo `radio.group`/Alpine
explícito; documentación alineada.

---

## Apéndice A — Trazabilidad requisito → prueba (CP-01…CP-12)

| CP | Criterio (plan §6.2) | Prueba/evidencia en repo | Fase |
|---|---|---|---|
| CP-01 | Actas por ubicación (3/29/112) | Conteos en portal/backoffice; universos oficiales ⏳ EXT | 4 |
| CP-02 | Cobertura municipal (CHERÁN) | `CoberturaServiceTest` + gate + vistas | 1 |
| CP-03 | Votos acumulados GUB | Agregados de entidad + texto pendiente ratificación editorial | 3–4 |
| CP-04 | MR/RP diputaciones sin duplicar | `PublicacionCorteTest::test_diputaciones_sepura_mr_y_rp_sin_duplicacion` + portal | 3 |
| CP-05 | Ventajas territoriales | ⏳ Pendiente (requiere catálogos reales/mapas) | — |
| CP-06 | Porcentajes truncados | `PublicacionCorteTest::test_porcentajes_se_truncan_no_redondean` (55/445→12.3595) | 3 |
| CP-07 | Totales CSV vs pantalla | `ConciliacionTest` (interna) + `SimulacionTest` (externa sintética); CSV expediente ⏳ EXT | 3, 6 |
| CP-08 | Contabilización | `ContabilizacionValidacionTest` + regla CONTABILIZADA=1 | 2 |
| CP-09 | Captura redundante | `CapturaRedundanteTest`, `FlujoCapturaRedundanteTest`, `RpSoloCasillasEspecialesTest` + trigger ceguedad | 2 |
| CP-10 | Publicación inmutable | `SnapshotInmutableTest` (modelo + trigger) + guards + `CierrePublicacionTest` | 3, 8 |
| CP-11 | Formato 18.5 | `Exportacion185Test` (estructura provisional ABIERTO-06) | 3 |
| CP-12 | Seguridad y continuidad | `SeguridadTest`, `AuditoriaInmutableTest`, `CacheSerializationTest`, RUNBOOK; pentest/restauración ⏳ EXT | 1, 5, 6 |

## Apéndice B — Catálogo de comandos Artisan propios

| Comando | Fase | Propósito |
|---|---|---|
| `catalog:import {tipo} {archivo}` | 1 | Importación CSV de catálogos con validación |
| `prep:corte {--eleccion\|--todos}` | 3 | Generar corte de publicación |
| `prep:conciliar` | 3 | Conciliación interna totales vs resumen vs agregados |
| `prep:cierre {--eleccion}` | 8 | Cierre formal de publicación + auditoría |
| `prep:informe-jornada` | 8 | Pre-informe de jornada (métricas operativas) |
| `prep:verificar-hashes {--muestra}` | 6 | Verificación profunda SHA-256 con detección de corrupción |
| `prep:token-servicio` | 5 | Emisión/rotación de tokens de servicio (ability + expiración) |
| `prep:ensayo-general` | 7 | Ensayo general de 7 pasos con veredicto |
| `sistema:salud {--json}` | 6 | Diagnóstico de salud (exit 0/1/2) |
| `simulacion:generar` | 6 | Generación sintética determinista `[SIMULADO]` |
| `simulacion:corte` | 6 | Corte dentro de simulacro |
| `simulacion:cargar` | 6 | Carga idempotente de paquetes propios |
| `simulacion:conciliar` | 6 | Conciliación externa CP-07 vs paquete de referencia |

## Apéndice C — Pendientes externos (⏳ EXT, no implementables por el agente)

| Pendiente | Responsable | Trazabilidad |
|---|---|---|
| Pentest autorizado independiente + reverificación | Auditor IEM | RD-088, Gate 6/7 |
| Ejecución k6 y DAST en ambiente QA IEM | Coordinación Informática | RD-088, Gate 5 |
| Carga de catálogos oficiales vía ETL + congelamiento D-2 | IEM/DEOE | Gate 7, `docs/CONGELAMIENTO.md` |
| CSV de referencia del prototipo (expediente) | Secretaría Técnica COTAPREP | CP-07 externo |
| Restauración real de respaldos en infraestructura IEM | Coordinación Informática | RUNBOOK §5, CP-12 |
| UAT COTAPREP | COTAPREP | Gate 6, guion en RUNBOOK |
| Ratificaciones ABIERTO-01/02/03/06 (DEOE/editorial/RE) | DEOE / Secretaría Técnica | `docs/HALLAZGOS_ESTADO.md` |
| Cotejo H-01/H-08/H-09 con informe v3.0 | Secretaría Técnica | `docs/HALLAZGOS_ESTADO.md` |
| DDL PostgreSQL 16 en QA IEM (hoy MySQL 8.4 en dev) | Coordinación Informática | `docs/DESVIACIONES_MYSQL.md` |
| Habilitación CI/secret scanning en GitHub IEM | Informática IEM | RD-027/036 |
| Jornada real 6-jun-2027 + post-mortem final | IEM + tercero | Fase 8 |

## Apéndice D — Particularidades conocidas (evitar regresiones)

1. **`serializable_classes` (crítico):** nunca poner `false` ni `true` en `config/cache.php`;
   mantener la whitelist explícita. phpunit usa `CACHE_STORE=array` (sin serialización) y
   **oculta** este bug — verificar siempre con doble petición real en store `database`/`redis`.
2. **PHPStan nivel 7:** `option()` devuelve unión (`string|bool|null`) — usar
   `$this->input->getOption()` en comandos; evitar `?-> ?? x` (nullsafe.neverNull); casts
   `(string)` sobre enteros en offsets se marcan.
3. **Flux:** los iconos son un subset de Heroicons — validar el nombre en los stubs antes de
   usarlo; `flux:select` (free, variante default) renderiza `<select>` nativo con slot de
   `<option>`; `flux:table.cell` renderiza `<td>` (para `th scope="row"` usar `<th>` crudo con
   clases de celda); el portal **no** carga `@fluxScripts` (solo componentes de display).
4. **Carbon 3:** `now()` se serializa como `Carbon\CarbonImmutable` — la whitelist incluye las
   tres variantes de Carbon.
5. **Seeders de desarrollo:** la BD dev puede quedar con seeds antiguos (p. ej. faltaba
   `acopio.ejecutar`); ante 403 inesperados de permisos, re-ejecutar `RolesPermisosSeeder`
   (idempotente).
6. **Captura y roles:** `/backoffice/captura` exige además el **rol `capturista`** (no basta
   `captura.ejecutar`) — separación de funciones RD-005; el 403 del admin ahí es diseño.
7. **`public/hot`:** si existe, `@vite` apunta al dev server (5173); para smoke tests
   server-side sin assets, es inofensivo pero conviene eliminarlo en réplica.
8. **Migraciones MySQL:** el DDL PostgreSQL de `AGENTS/` no se ejecuta tal cual; la adaptación
   vive en `database/migrations/2026_12_28_100004_*` y se documenta en `docs/DESVIACIONES_MYSQL.md`.

---

*Documento generado como entregable de planificación ejecutable. Su cumplimiento es verificable
vía el anexo RD-001…RD-112, la matriz de cumplimiento y la suite de pruebas; toda excepción debe
quedar registrada y aprobada por el IEM (RD-008).*