# Módulos del sistema web PREP 2027 — definición de desarrollo en Laravel

**Versión:** v1.0 · 28-dic-2026 · **Estado:** para validación en Gate 0
**Stack ratified:** Laravel 13 · PHP 8.6+ · Livewire 4 · Tailwind 4 · Alpine.js · PostgreSQL 16 · Redis + Horizon · S3/MinIO · Nginx + PHP-FPM.
**Vínculos:** `Plan_desarrollo_sistema_web_PREP.md` (alcance §2.1), `DER_BaseDatos_PREP_v0.1.md` + `ddl_prep_2027_v0.1.sql` (33 tablas / esquemas `cat`,`seg`,`oltp`,`pub`), `Plan_Implementacion_Desarrollo_PREP_v1.0.md` + `Anexo_Reglas_Desarrollo_PREP_v1.0.md` (reglas RD-001…RD-112), `Diagramas_Procesos_PREP_v0.1.md`.

---

## 1. Principios de arquitectura

1. **Monolito modular** (no microservicios): un solo despliegue Laravel con límites de dominio claros por módulo. Reduce complejidad operativa para un equipo pequeño y una jornada de alta presión; los módulos se comunican por servicios/eventos internos, no por red.
2. **Separación lectura/escritura** (DER §3.2 / plan §3.2): la escritura ocurre en esquemas `oltp`/`cat`; el portal y la API pública leen **solo** de `pub`. El módulo `Publicacion` es la única frontera entre ambos mundos.
3. **Seguridad por diseño** (RD-001): cada módulo nace con sus policies, validación de entrada, bitácora y controles ASVS L2; nada de seguridad "después".
4. **Testabilidad**: cada módulo trae sus pruebas Pest (unitarias + feature) y los módulos críticos se mapean a los casos CP-01…CP-12.
5. **Idempotencia y cola** para todo proceso largo (publicación, empaquetado, generación de imágenes, integraciones) vía Horizon.

## 2. Vista general de módulos (14)

| # | Módulo | Capa | Propósito | Esquema DER principal | Gate |
|---|---|---|---|---|---|
| 1 | **Identidad** | Transversal | Usuarios, roles, permisos, sesiones, MFA | `seg` | 1 |
| 2 | **Auditoría** | Transversal | Bitácora de sistema + cadena de custodia electoral | `seg`, `oltp` | 1 |
| 3 | **Catálogos** | Dominio | Catálogos electorales y territoriales | `cat` | 1 |
| 4 | **Actas** | Dominio | Ciclo de vida del acta, estados, incidencias | `oltp` | 2 |
| 5 | **Imágenes** | Dominio | Imágenes de acta, hash SHA-256, visor, calidad | `oltp` | 2 |
| 6 | **Captura** | Dominio | Captura redundante ciega + comparación automática | `oltp` | 2 |
| 7 | **Validación** | Dominio | Resolución de discrepancias y contabilización | `oltp` | 2 |
| 8 | **Publicación** | Dominio | Cortes, agregados, snapshots inmutables, Formato 18.5 | `pub` | 3 |
| 9 | **Integraciones** | Dominio | Ingesta segura PREP Casilla / CRID / escáneres | `oltp` | 5 |
| 10 | **Simulación** | Dominio | Carga de paquetes simulados, simulacros, conciliación | `pub`,`cat` | 6 |
| 11 | **Operación** | Transversal | Monitoreo, salud, tareas programadas, reportes | (transversal) | 6 |
| 12 | **Portal** | Interfaz | Portal público de resultados (ciudadanía) | lee `pub` | 4 |
| 13 | **Backoffice** | Interfaz | Panel interno de operación (CATD/CCV/DEOE/Informática) | `oltp`,`cat` | 2 |
| 14 | **API pública** | Interfaz | API de solo lectura versionada (portal, difusores) | lee `pub` | 3 |

> **Convención de nombres:** los módulos de dominio se implementan como `app/Modules/<Dominio>/`; los de interfaz como `app/Modules/Portal/` y `app/Modules/Backoffice/` (componentes Livewire + controladores web) y `app/Modules/ApiPublica/` (controladores API + resources).

## 3. Dependencias entre módulos

```mermaid
flowchart TD
    subgraph IF["Capa de interfaz"]
        Portal["Portal (público)"]
        BO["Backoffice (interno)"]
        API["API pública (solo lectura)"]
    end
    subgraph DOM["Capa de dominio"]
        CAP["Captura"]
        VAL["Validación"]
        ACT["Actas"]
        IMG["Imágenes"]
        CAT["Catálogos"]
        PUB["Publicación (incl. Formato 18.5)"]
        INT["Integraciones"]
        SIM["Simulación"]
    end
    subgraph TRA["Transversal"]
        ID["Identidad"]
        AUD["Auditoría"]
        OPE["Operación"]
    end

    BO --> CAP & VAL & ACT & IMG & CAT & PUB & INT
    Portal --> API
    API --> PUB
    CAP --> ACT & IMG & CAT & ID
    VAL --> ACT & CAP & ID
    ACT --> CAT & IMG
    IMG --> ACT & CAT
    PUB --> ACT & VAL & CAT
    INT --> ACT & IMG & CAT
    SIM --> PUB & CAT & ACT
    ID --> AUD
    AUD -.-> CAP & VAL & ACT & PUB
    OPE -.-> PUB & CAP & INT
```

**Regla de dependencia:** los módulos de dominio **nunca** dependen de la capa de interfaz; `Portal`/`Backoffice`/`API pública` consumen servicios de dominio. `Identidad` y `Auditoría` son usados por todos y no dependen de nadie.

## 4. Definición por módulo

### 4.1 Identidad (`app/Modules/Identidad`) — transversal
- **Propósito:** autenticación, autorización, sesiones y MFA para todos los roles del sistema.
- **Roles:** administrador del sistema, y todos los demás (autentican aquí).
- **Tablas DER:** `seg.usuarios`, `seg.roles`, `seg.permisos`, `seg.rol_permiso`, `seg.usuario_rol`, `seg.sesiones`.
- **Artefactos Laravel:** Models `Usuario`, `Rol`, `Permiso`; migraciones; `AuthController` (login/logout/2FA), middleware `EnsureMfa`, policies por recurso, gates, notificaciones de acceso, comandos de rotación/revocación.
- **Reglas RD:** RD-053…057 (credenciales/MFA/rotación), RD-067 (autenticación robusta), RD-068 (autorización), RD-076 (sesiones seguras).
- **Depende de:** Auditoría (registra accesos). **Depende de él:** todos.
- **Gate:** 1 (base técnica). **Aceptación:** prueba de MFA y de bloqueo sin segundo factor; sesiones expiran y se revocan.

### 4.2 Auditoría (`app/Modules/Auditoría`) — transversal
- **Propósito:** bitácora inmutable de acciones del sistema y cadena de custodia electoral por acta.
- **Tablas DER:** `seg.auditoria` (sistema), `oltp.eventos_trazabilidad` (custodia electoral).
- **Artefactos Laravel:** Models `Auditoria`, `EventoTrazabilidad`; middleware/observer que emite eventos de auditoría; servicio `CustodiaService` (append-only); trigger de inmutabilidad ya en DDL; consultas de bitácora para reportes.
- **Reglas RD:** RD-006, RD-071 (auditoría inmutable), RD-079…084 (logs estructurados, sin secretos, NTP, retención).
- **Gate:** 1. **Aceptación:** UPDATE/DELETE sobre bitácoras rechazados; toda transición de acta queda registrada con usuario/fecha/motivo.

### 4.3 Catálogos (`app/Modules/Catalogos`) — dominio
- **Propósito:** catálogos electorales y territoriales que alimentan todo el sistema (universo de actas esperadas, opciones de voto, casillas).
- **Roles:** administradores (carga), consulta para todos.
- **Tablas DER:** `cat.entidades`, `cat.municipios`, `cat.distritos_locales`, `cat.secciones`, `cat.modalidades`, `cat.tipos_casilla`, `cat.tipos_acta`, `cat.elecciones`, `cat.casillas`, `cat.partidos`, `cat.opciones_voto`, `cat.opcion_partidos`, `cat.actas_esperadas`, `cat.mapeo_estados_exportacion`.
- **Artefactos Laravel:** Models por catálogo; importadores CSV/ETL (comandos `catalog:import`); CRUD administrativo en Backoffice; vistas de control `v_cobertura_territorial`, `v_municipios_sin_casillas`; servicio `CoberturaService` que **bloquea publicación** si hay cobertura inconsistente (gate de H-02/DB-01).
- **Reglas RD:** RD-011 (validación de carga), RD-013 (acceso a datos), RD-064 (configuración), reglas de cobertura del DER.
- **Gate:** 1. **Aceptación:** carga de catálogos oficiales completa (municipios 1–113); detección de CHERÁN/IDs faltantes; importadores reversibles.

### 4.4 Actas (`app/Modules/Actas`) — dominio
- **Propósito:** ciclo de vida del acta PREP (máquina de estados del acta), registro de actas fuera de catálogo e incidencias.
- **Roles:** operación CATD/CCV, coordinación.
- **Tablas DER:** `oltp.actas`, `oltp.incidencias`; transiciones registradas en `oltp.eventos_trazabilidad`.
- **Artefactos Laravel:** Model `Acta`; servicio `ActaStateMachine` (transiciones válidas, bloqueo desde `publicada`); eventos `ActaAcopiada`, `ActaDigitalizada`, `ActaPublicada`…; listeners que escriben custodia; CRUD de incidencias; comandes de recepción en CATD.
- **Reglas RD:** RD-068 (separación de funciones), RD-071 (bitácora), RD-072 (inyección), RD-011.
- **Depende de:** Catálogos, Imágenes. **Gate:** 2. **Aceptación:** ningún acta retrocede desde `publicada`; fuera de catálogo se registra y publica aparte (CP-08).

### 4.5 Imágenes (`app/Modules/Imágenes`) — dominio
- **Propósito:** almacenamiento, hash, calidad y visor de las imágenes de acta (origen CATD, casilla o PREP Casilla).
- **Tablas DER:** `oltp.actas_imagenes` (hash SHA-256 por imagen, versión, origen, calidad).
- **Artefactos Laravel:** Model `ActaImagen`; servicio `ImagenService` (hash SHA-256 al subir, verificación, almacenamiento S3/MinIO fuera de webroot); jobs de miniaturas/optimización; visor (Livewire) con control de acceso por rol; validación MIME/tamaño real.
- **Reglas RD:** RD-015 (carga segura), RD-070 (hash por imagen), RD-075 (control de acceso a archivos), DB-05.
- **Gate:** 2. **Aceptación:** hash verificable por imagen; acceso a imagen no autorizado es rechazado; calidad registrada.

### 4.6 Captura (`app/Modules/Captura`) — dominio
- **Propósito:** captura redundante (intentos 1, 2, 3 ciegas), asignación automática y comparación.
- **Roles:** capturistas 1–3 ( roles distintos), coordinadores.
- **Tablas DER:** `oltp.capturas`, `oltp.comparaciones`; usa `cat.opciones_voto` para los campos de voto.
- **Artefactos Laravel:** Models `Captura`, `Comparacion`; servicio `AsignacionService` (asigna capturista distinto por intento, fuerza ceguedad); servicio `ComparacionService` (1vs2, 2vs3); jobs de comparación; trigger/validación de ceguedad ya en DDL; UI de captura en Backoffice (Livewire) sin acceso a capturas previas en intentos 2/3.
- **Reglas RD:** RD-030 (doble revisión código crítico), RD-068, RD-072.
- **Gate:** 2. **Aceptación (CP-09):** 1=2 concluye; discrepancia→3; 2=3 concluye; si no, a Validación; un capturista no repite intento.

### 4.7 Validación (`app/Modules/Validación`) — dominio
- **Propósito:** resolución de discrepancias remitidas por captura/verificación y aplicación de reglas de contabilización.
- **Roles:** validadores, coordinación de validación (autorización excepcional).
- **Tablas DER:** `oltp.validaciones`; actualiza `oltp.actas.contabilizada` y `motivo_no_contabilizacion`.
- **Artefactos Laravel:** Model `Validacion`; servicio `ContabilizacionService` (reglas "Excede lista nominal", "Todos ilegibles y/o sin dato"); UI de validación con cotejo contra imagen; autorización de coordinador; eventos hacia Actas/Publicación.
- **Reglas RD:** RD-030, RD-068.
- **Gate:** 2. **Aceptación (CP-08):** actas no contabilizadas se publican pero no suman; motivo tipificado obligatorio; no se altera el contenido del acta.

### 4.8 Publicación (`app/Modules/Publicación`) — dominio (incl. submódulo **Formato 18.5**)
- **Propósito:** generación de cortes (≥3/hora), agregados, snapshots inmutables y empaquetado Formato 18.5 (ZIP/CSV/LEEME/hashes).
- **Roles:** coordinación de operación / informática (disparo y aprobación), sistema (ejecución).
- **Tablas DER:** `pub.cortes_publicacion`, `pub.resumenes_corte`, `pub.resultados_agregados`, `pub.actas_publicadas`, `pub.archivos_publicados`.
- **Artefactos Laravel:** Models por tabla; job `GenerarCorte` (cola Horizon); servicio `AgregacionService` (aplica CONTABILIZADA=1, separa MR/RP, truncamiento 4 decimales); submódulo `Exportacion185` (generador CSV/ZIP/LEEME con nomenclatura oficial, hash SHA-256 por archivo y paquete, catálogo de candidaturas); servicio `SnapshotService` (inmutabilidad); comandos programados (scheduler) para cortes.
- **Reglas RD:** RD-038/039/050 (artefactos firmados, SBOM), RD-070 (hash), RD-071, CP-04/06/07/10/11.
- **Gate:** 3. **Aceptación:** paquete 18.5 conciliado contra CSV de referencia; totales exactos (CP-07); publicación inmutable (CP-10); MR/RP sin duplicar (CP-04).

### 4.9 Integraciones (`app/Modules/Integraciones`) — dominio
- **Propósito:** ingesta segura de imágenes y metadatos desde PREP Casilla (app INE), CRID y equipos de digitalización CATD.
- **Tablas DER:** `oltp.actas_imagenes` (origen `PREP_Casilla`/`Casilla`), `oltp.actas`, `oltp.eventos_trazabilidad`.
- **Artefactos Laravel:** controladores API de recepción (`/api/ingesta`), autenticación de servicios (tokens Sanctum con scope mínimo, expiración), validación de metadatos, idempotencia (clave de deduplicación), reintentos con cola, verificación de integridad (hash), allowlist de origem; RoE de integración documentadas.
- **Reglas RD:** RD-011, RD-056 (cuentas de servicio), RD-065 (segmentación), RD-073.
- **Gate:** 5. **Aceptación:** ingesta idempotente (reenvío no duplica); imagen rechazada si hash no verifica; solo orígenes autorizados.

### 4.10 Simulación (`app/Modules/Simulación`) — dominio
- **Propósito:** cargar paquetes CSV simulados, ejecutar simulacros, validar conciliaciones y generar cortes de prueba.
- **Tablas DER:** carga en `cat`/`oltp`/`pub` con datos sintéticos (RD-059/063).
- **Artefactos Laravel:** comandos `simulacion:cargar`, `simulacion:corte`, `simulacion:conciliar`; importador de `PREP/*.zip`; servicio de conciliación automática (totales vs esperado); generación de datos sintéticos; marcas visibles de "datos de prueba".
- **Reglas RD:** RD-059, RD-063 (solo datos simulados), RD-003 (evidencia).
- **Gate:** 6. **Aceptación:** simulacro reproduce cortes y concilia contra CSV de referencia; datos de prueba claramente marcados.

### 4.11 Operación (`app/Modules/Operación`) — transversal
- **Propósito:** monitoreo, salud del sistema, tareas programadas, respaldos, reportes de disponibilidad y alertas de jornada.
- **Artefactos Laravel:** dashboard de salud (comandos `sistema:salud`), integración Prometheus/Grafana o herramienta institucional, Sentry, comandos programados (limpieza, respaldos, verificación de hashes), runbooks, reportes operativos; alertamiento de anomalías.
- **Reglas RD:** RD-079…084 (logging/monitoreo), RD-062 (respaldos), RD-082 (monitoreo 24/7).
- **Gate:** 6. **Aceptación:** dashboard de jornada funcional; alerta probada en simulacro; restauración de respaldo verificada.

### 4.12 Portal (`app/Modules/Portal`) — interfaz (público)
- **Propósito:** portal público de resultados conforme al Manual PREP 2027 y plantillas INE.
- **Público:** ciudadanía, partidos, prensa.
- **Lee de:** `pub` (vía API pública o servicios de lectura), nunca de `oltp`.
- **Artefactos Laravel:** componentes Livewire/Blade (o Inertia) + Tailwind; páginas: inicio, guía, consulta por cargo, filtros territoriales, resultados por candidatura/partido, mapas (Leaflet/MapLibre), estadística distrital/municipal, "Tu Sección", acta digitalizada, share URL, ayuda, modo claro/oscuro, versión móvil, descargas; SEO y accesibilidad WCAG 2.2 AA.
- **Reglas RD:** RD-074 (cabeceras), RD-077 (errores sin filtración), RD-080 (sin dato innecesario), accesibilidad.
- **Gate:** 4. **Aceptación (CP-01…07):** vistas concilian con CSV; mapas/filtros coherentess; accesibilidad verificada; modo oscuro y móvil.

### 4.13 Backoffice (`app/Modules/Backoffice`) — interfaz (interno)
- **Propósito:** panel interno de operación para CATD, CCV, DEOE, Informática y coordinación.
- **Lee/escribe de:** `oltp`, `cat` (y `pub` en modo lectura para reportes).
- **Artefactos Laravel:** componentes Livewire + Tailwind; secciones: recepción/acopio (CATD), digitalización, captura (Livewire con ceguedad), verificación, validación, incidencias, consulta de actas, bitácoras, reportes operativos, administración de catálogos y usuarios; dashboards por rol.
- **Reglas RD:** RD-068 (separación de funciones por rol), RD-071 (bitácora), RD-030 (código crítico).
- **Gate:** 2 (núcleo) y 4 (reportes). **Aceptación:** cada rol ve solo lo que le corresponde; flujos CATD→CCV→validación→publicación navegables end-to-end.

### 4.14 API pública (`app/Modules/ApiPublica`) — interfaz (solo lectura)
- **Propósito:** API de consulta versionada para el portal, difusores oficiales e integraciones autorizadas.
- **Lee de:** solo `pub`.
- **Artefactos Laravel:** controladores API (`/api/v1/...`), API Resources, autenticación de difusores (tokens Sanctum scope lectura), rate limiting, caché (Redis), versionado, documentación (OpenAPI); endpoints de catálogos, resultados agregados, detalle de acta, imágenes, cortes y descargas.
- **Reglas RD:** RD-065 (lee solo pub), RD-068, RD-073 (rate limit), RD-074.
- **Gate:** 3. **Aceptación:** solo lectura (no expone escritura); versionada; concilia con CSV; rate limiting probado.

## 5. Estructura de directorios recomendada

```text
app/
├── Modules/
│   ├── Identidad/        # Models, Http, Policies, Middleware, Notifications
│   ├── Auditoria/        # Models, Services (CustodiaService), Observers
│   ├── Catalogos/        # Models, Console/Commands (import), Services (Cobertura)
│   ├── Actas/            # Model, Services (ActaStateMachine), Events, Listeners
│   ├── Imagenes/         # Model, Services (ImagenService), Jobs, Http/Visor
│   ├── Captura/          # Models, Services (Asignacion, Comparacion), Jobs, Http
│   ├── Validacion/       # Model, Services (Contabilizacion), Http
│   ├── Publicacion/      # Models, Jobs (GenerarCorte), Services (Agregacion, Snapshot,
│   │   └── Exportacion185/  # generador CSV/ZIP/LEEME + hashes
│   ├── Integraciones/    # Http/Api (ingesta), Services, Requests
│   ├── Simulacion/       # Console/Commands, Services (Conciliacion)
│   ├── Operacion/        # Console/Commands, Http/Dashboard, Runbooks
│   ├── Portal/           # Livewire/Blade + Http (público)
│   ├── Backoffice/       # Livewire/Blade + Http (interno, por rol)
│   └── ApiPublica/       # Http/Api/Controllers, Resources, Requests
├── Support/              # kernel compartido: traits, helpers, excepciones base
database/
├── migrations/           # por esquema (cat, seg, oltp, pub) — vía DDL v0.1
├── seeders/
routes/
├── web.php  ├── api.php  └── console.php
tests/
├── Unit/  ├── Feature/  └── Browser/   # Pest (+ Playwright para E2E)
```

## 6. Concerns transversales (comunes a todos los módulos)

| Concern | Implementación Laravel | Reglas |
|---|---|---|
| Autenticación/MFA | Sanctum (tokens API) + sesión web + middleware `EnsureMfa` | RD-054, RD-067 |
| Autorización | Policies + Gates por recurso y rol; denegación por defecto | RD-068, RD-005 |
| Validación de entrada | Form Requests + schemas explícitos; saneamiento de salida | RD-011, RD-072 |
| Auditoría | Observer/middleware → eventos → `Auditoria` + `EventoTrazabilidad` (append-only) | RD-006, RD-071 |
| Hashing/integridad | `ImagenService` (SHA-256 por imagen), `SnapshotService`, verificación en descarga | RD-070 |
| Colas | Jobs con Horizon (Redis) para publicación, imágenes, integraciones, conciliación | — |
| Caché | Redis para API pública y portal (lectura de `pub`) | RD-065 |
| Almacenamiento | Flysystem/S3 (MinIO) fuera de webroot, versiones inmutables | RD-015, RD-075 |
| Errores/monitoreo | Manejo global sin filtración + Sentry + logs estructurados JSON | RD-016, RD-077, RD-079 |
| Pruebas | Pest (unit/feature/browser) + Playwright E2E + k6 carga | RD-085…090 |

## 7. Orden de construcción (alineado a sprints y gates)

| Sprint / Fase | Módulos que se construyen/ endurecen | Gate |
|---|---|---|
| S0 (Fase 0) | Esqueleto, `Support`, modelo de amenazas, selección de auditor | Gate 0 |
| S1–S2 (Fase 1) | **Identidad, Auditoría, Catálogos**, esqueleto Backoffice/Portal, CI/CD con checks | Gate 1 |
| S3–S4 (Fase 2) | **Actas, Imágenes, Captura, Validación**, Backoffice núcleo operativo | Gate 2 |
| S5–S6 (Fase 3) | **Publicación (+ Formato 18.5), API pública**, pipeline de cortes | Gate 3 |
| S7–S8 (Fase 4) | **Portal** completo (mapas, Tu Sección, accesibilidad), reportes Backoffice | Gate 4 |
| S9–S10 (Fase 5) | **Integraciones**, pruebas E2E/carga, cierre H/DB de seguridad | Gate 5 |
| S11–S12 (Fase 6) | **Simulación, Operación**, pentest + reverificación, UAT | Gate 6 |
| S13 (Fase 7) | Congelación, réplica de producción, ensayo general | Gate 7 |
| Guardia (Fase 8) | **Operación** de jornada, monitoreo 24/7, cierre | — |

## 8. Trazabilidad módulo → pruebas CP y reglas RD

| Módulo | Casos CP | Reglas RD principales |
|---|---|---|
| Captura | CP-09 | RD-030, RD-068, RD-072 |
| Validación | CP-08 | RD-030, RD-068 |
| Publicación / Formato 18.5 | CP-04, CP-06, CP-07, CP-10, CP-11 | RD-038, RD-039, RD-050, RD-070, RD-071 |
| Portal | CP-01, CP-02, CP-03, CP-05 | RD-074, RD-077, accesibilidad |
| API pública | CP-07, CP-12 | RD-065, RD-073 |
| Integraciones | CP-12 | RD-011, RD-056, RD-065, RD-073 |
| Identidad / Auditoría | CP-12 | RD-053…057, RD-067, RD-006, RD-071 |
| Simulación / Operación | CP-12 | RD-059, RD-063, RD-082 |

## 9. Pendientes que afectan esta definición `[PEND]`

| ID | Asunto | Gate |
|---|---|---|
| PEND-12 | ¿Portal en Blade/Livewire puro o SPA (Vue 3 + Inertia)? (plan §3.1 lo deja abierto) | 0 |
| PEND-13 | ¿Mapas con Leaflet o MapLibre? (licencias/rendimiento) | 0 |
| PEND-14 | ¿Herramienta de monitoreo institucional o Prometheus/Grafana? | 0 |
| PEND-15 | Nivel de Larastan/PHPStan por módulo (relacionado con PEND-03 del plan) | 0 |

---
*Definición de módulos como entregable de Fase 0. Cada módulo debe cumplir las reglas RD de su ficha y evidenciarse en el paquete de aceptación del gate correspondiente (RD-106, RD-109).*
