# Sistema Web del PREP — Michoacán 2026–2027

Sistema web del **Programa de Resultados Electorales Preliminares (PREP)** del
**Instituto Electoral de Michoacán (IEM) — COTAPREP 2026–2027**, para el
Proceso Electoral Ordinario Local (gubernatura, diputaciones locales y
ayuntamientos).

- **Jornada electoral:** 6 de junio de 2027
- **Modelo de ejecución:** tercero especializado bajo rectoría del IEM (Acuerdo IEM-CG-80/2026)
- **Estado del repositorio:**
  - **Fase 1 completada:** base técnica — modelo de datos MySQL (33 tablas, 14 triggers,
    4 vistas), Identidad (roles/permisos/MFA), Auditoría (bitácora + custodia con hash
    encadenado), Catálogos (importador CSV + cobertura territorial), CI.
  - **Fase 2 completada (pendiente validación Gate 2):** núcleo operativo — máquina de
    estados del acta, recepción/acopio CATD, imágenes con hash SHA-256 por imagen,
    captura redundante ciega con comparación automática (CP-09), contabilización
    automática y validación con autorización excepcional (CP-08), backoffice operativo.
  - **Fase 3 completada (pendiente validación Gate 3):** pipeline de publicación —
    cortes versionados con snapshots inmutables, agregados con regla `CONTABILIZADA=1`
    y porcentajes truncados (CP-04/06/07), paquete **Formato 18.5** (CSV/ZIP/LEEME con
    hashes SHA-256, CP-11), conciliación interna, API pública v1 de solo lectura y
    backoffice de publicación. Estructura 18.5 **provisional** (ABIERTO-06).
  - **Fase 4 completada (pendiente validación Gate 4):** portal público navegable —
    portada por elección, resultados con filtros territoriales y URL compartible,
    actas publicadas + "Tu Sección", visor de acta digitalizada, historial de cortes
    con hashes, guía de lectura y descargas 18.5; modo claro/oscuro, marca `[SIMULADO]`
    visible y cabeceras de seguridad (RD-074). Lee exclusivamente de `pub` (RD-065).
  - **Fase 5 completada (pendiente validación Gate 5):** integraciones — ingesta
    segura `POST /api/ingesta/imagenes` (token Sanctum con ability/expiración RD-056,
    allowlist de orígenes, hash verificado, idempotente, rate limited), pruebas E2E
    del ciclo completo, baseline de seguridad (ASVS L2 parcial) y script de carga
    k6. Informe: `docs/INFORME_PRUEBAS_FASE5.md`; hallazgos: `docs/HALLAZGOS_ESTADO.md`.
  - **Fase 6 completada (pendiente validación Gate 6):** simulacros autónomos con
    datos sintéticos deterministas `[SIMULADO]` (`simulacion:generar/corte/conciliar/cargar`,
    conciliación externa contra CSV de referencia, CP-07) y operación de jornada
    (`sistema:salud`, dashboard `/backoffice/salud`, `prep:verificar-hashes` con
    detección de corrupción, scheduler de poda/verificación). Runbook operativo:
    `docs/RUNBOOK.md`; informe: `docs/INFORME_PRUEBAS_FASE6.md`.
  - **Fase 7 completada (pendiente validación Gate 7):** estabilización y
    preparación de salida — `prep:ensayo-general` (réplica de producción: salud →
    datos → corte → conciliaciones interna/externa → hashes, con veredicto),
    `docs/CHECKLIST_GO_NOGO.md` (gate 7), `docs/PLAN_GUARDIA.md` (jornada) y
    `docs/CONGELAMIENTO.md` (código/datos/configuración + réplica + rollback).
    Etiqueta de congelación: `gate7-rc1`.
  - **Fase 8 completada en repo (ejecución real: jornada 6-jun):** cierre
    formal de publicación (`prep:cierre`: conciliación previa + hashes del
    paquete + historial `cerrado` + auditoría `publicacion.cierre` + guard de
    no-nuevos-cortes) y pre-informe de jornada (`prep:informe-jornada`,
    insumo del post-mortem). Centro de monitoreo y cortes: Fases 6–7.
    Pendientes externos: jornada real, post-mortem final, UAT/pentest IEM.
  - **Interfaz de usuario completada (post-Fase 8):** backoffice y portal
    migrados a componentes **Flux UI (free + Pro)** — sidebar de navegación
    por permisos, `card`/`badge`/`callout`/formularios/`table`/`pagination`
    y `flux:timeline` (Pro) para la cadena de custodia. Incluye fix crítico
    de caché (`serializable_classes`): el default seguro de Laravel 13
    rompía portal y API (500) en cada acierto de caché con store
    `database`/`redis`. Suite: **192 pruebas**. Ver §Interfaz de usuario.
  - Ver `docs/DESVIACIONES_MYSQL.md` para la adaptación del DDL PostgreSQL a MySQL.

El sistema cubre el ciclo completo del PREP: recepción y acopio de actas en CATD,
digitalización, **captura redundante ciega** (3 intentos), verificación, validación,
publicación inmutable por cortes (≥3 actualizaciones/hora) y generación de la base
de datos descargable en **Formato 18.5** (CSV/ZIP con `LEEME.txt` y hashes SHA-256),
además del portal público de resultados y una API pública de solo lectura.

---

## Stack tecnológico

| Capa | Tecnología |
|---|---|
| Backend / Framework | Laravel 13 · PHP 8.3+ (objetivo institucional 8.6+) |
| Frontend | Livewire 4 + **Flux UI (free + Pro)** · Tailwind CSS 4 · Alpine.js · Vite · Blaze (optimizador de componentes Blade) |
| Autenticación | Laravel Fortify · `@laravel/passkeys` |
| Base de datos (desarrollo) | MySQL 8.4 — meta de producción/QA **PostgreSQL 16+** (DDL en `AGENTS/`; ver `docs/DESVIACIONES_MYSQL.md`) |
| Colas / caché (objetivo) | Redis + Laravel Horizon |
| Almacenamiento (objetivo) | S3 compatible (MinIO), fuera del webroot |
| Calidad de código | Laravel Pint (PSR-12) · Larastan/PHPStan · PHPUnit/Pest |
| Servidor (objetivo) | Nginx + PHP-FPM |

---

## Documentación del proyecto (`AGENTS/`)

La carpeta [`AGENTS/`](AGENTS/) contiene la especificación completa del sistema
(entregables de Fase 0, pendientes de validación en el **Gate 0** — 15-ene-2027):

| Documento | Contenido |
|---|---|
| `Plan_desarrollo_sistema_web_PREP.md` | Plan maestro: alcance funcional, arquitectura, modelo de datos inicial, 9 fases (dic-2026 → jun-2027), gates 0–7, plan de pruebas y criterios de éxito. |
| `Plan_Implementacion_Desarrollo_PREP_v1.0.md` | Cómo se construye: SDLC seguro (NIST SSDF), modelo de ejecución IEM/tercero, política de ambientes y datos, gobernanza. |
| `Anexo_Reglas_Desarrollo_PREP_v1.0.md` | **112 reglas obligatorias de desarrollo (RD-001…RD-112)** con método de verificación: código, Git Flow, CI/CD, secretos, OWASP ASVS L2, ambientes, incidentes y entrega. |
| `Matriz_Cumplimiento_Seguridad_v1.0.md` | Mapeo ASVS L2 / NIST SSDF / OWASP Top 10 ↔ reglas RD ↔ pruebas. |
| `Modulos_Laravel_PREP_v1.0.md` | Definición de los **14 módulos** en `app/Modules/`, dependencias, artefactos Laravel y orden de construcción por sprints. |
| `DER_BaseDatos_PREP_v0.1.md` | Diagrama Entidad-Relación: **33 tablas en 4 esquemas** (`cat`, `seg`, `oltp`, `pub`), decisiones de diseño D-01…D-12 y decisiones abiertas ABIERTO-01…07. |
| `ddl_prep_2027_v0.1.sql` | DDL ejecutable para PostgreSQL 16+ (borrador pendiente de ejecutar en QA — hallazgo DB-03). |
| `Diagramas_Procesos_PREP_v0.1.md` | Diagramas de procesos del flujo operativo PREP. |
| `Glosario_Proyecto_PREP.md` | Glosario oficial: instituciones, fases, reglas de contabilización, roles y términos técnicos. |
| `Resumen_Ejecutivo_DER_v0.1.md` | Resumen ejecutivo del modelo de datos. |
| `Archivos_a_revisar_desarrollo_sistema_PREP.md` | Guía del expediente fuente (PTO, Manuales PREP 2027, Formatos 18.5/18.10, CSV de prueba) y orden de lectura recomendado. |

### Documentos de referencia externa (no están en el repo)

PTO 03-dic-2026 · Manual PREP 2027 (formato UTSI) · Reglamento de Elecciones del
INE (Anexos 13 y 18.5) · paquetes CSV de prueba `PREP/*.zip` (corte simulado
`20270606_2200`) · informe de auditoría del prototipo v3.0 (hallazgos H-01…H-10,
DB-01…DB-06).

---

## Arquitectura

Monolito modular Laravel con **separación lectura/escritura**:

- **Escritura (`oltp`, `cat`, `seg`):** captura, verificación, validación, catálogos y seguridad.
- **Lectura (`pub`):** publicación inmutable — cortes versionados, agregados y snapshots.
  El **portal público y la API leen exclusivamente de `pub`**; la publicación ocurre
  como ETL por corte (mínimo 3/hora), con `CONTABILIZADA=1` como regla de oro para
  los agregados y separación MR/RP en diputaciones.

Módulos previstos (`app/Modules/`, ver `AGENTS/Modulos_Laravel_PREP_v1.0.md`):
Identidad, Auditoría, Catálogos, Actas, Imágenes, Captura, Validación,
Publicación (incl. Formato 18.5), Integraciones, Simulación, Operación, Portal,
Backoffice y API pública.

---

## Requisitos

- PHP ≥ 8.3 con extensiones de Laravel 13
- Composer 2
- Node.js + npm
- SQLite (desarrollo) / PostgreSQL 16+ (QA, simulacros y producción)

## Instalación

```bash
# Instalación completa (composer install + .env + key + migrate + npm)
composer setup

# O paso a paso:
composer install
cp .env.example .env
php artisan key:generate
# crear BD y usuario MySQL (ver sección "Base de datos (desarrollo)")
php artisan migrate --seed
npm install
npm run build
```

## Desarrollo

```bash
composer dev          # servidor Laravel + Vite + colas (artisan dev)
npm run dev           # Vite en modo desarrollo (assets)
```

### Base de datos (desarrollo)

El desarrollo usa **MySQL 8.4** (la meta de producción/QA es PostgreSQL 16+ con
el DDL de `AGENTS/`; la adaptación y su trazabilidad están en
[`docs/DESVIACIONES_MYSQL.md`](docs/DESVIACIONES_MYSQL.md)).

| BD | Uso |
|---|---|
| `prep2027` | Desarrollo local |
| `prep2027_test` | Pruebas (`phpunit.xml`) |

Creación inicial (como root de MySQL):

```sql
CREATE DATABASE prep2027 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE prep2027_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'prep'@'localhost' IDENTIFIED BY '<password>';
GRANT ALL PRIVILEGES ON prep2027.* TO 'prep'@'localhost';
GRANT ALL PRIVILEGES ON prep2027_test.* TO 'prep'@'localhost';
SET PERSIST log_bin_trust_function_creators = 1;  -- triggers con binary logging
```

Configura `.env` con `DB_DATABASE=prep2027`, `DB_USERNAME=prep` y su password,
y ejecuta:

```bash
php artisan migrate --seed   # estructura + catálogos maestros + roles + admin
```

Semillas: catálogos maestros (entidad, elecciones, partidos, modalidades,
mapeo de estados), 9 roles y 14 permisos, y usuario administrador de
desarrollo `admin@prep.iem.local` (password en `SEED_ADMIN_PASSWORD` del
`.env`). Los catálogos territoriales oficiales **no** se siembran: se importan
con el importador CSV desde fuentes IEM/INE (RD-059/RD-063: datos reales solo
en ambientes IEM).

### Importador de catálogos CSV

```bash
php artisan catalog:import municipios tests/Fixtures/csv/municipios_sinteticos.csv
php artisan catalog:import distritos  tests/Fixtures/csv/distritos_sinteticos.csv
php artisan catalog:import secciones  tests/Fixtures/csv/secciones_sinteticos.csv
php artisan catalog:import casillas   tests/Fixtures/csv/casillas_sinteticas.csv
# --dry-run valida sin escribir; --entidad=16 (Michoacán)
```

Importación atómica: cualquier fila inválida revierte todo (RD-011). Fixtures
de `tests/Fixtures/csv/` son **sintéticos** (20 municipios de prueba).

### Backoffice (Fase 2 — núcleo operativo)

Rutas bajo `/backoffice` (auth + verified + MFA para roles críticos; acceso por
permiso y separación de funciones RD-005/RD-068):

| Ruta | Función | Permiso |
|---|---|---|
| `/backoffice` | Panel con accesos por rol | — |
| `/backoffice/actas` | Listado y filtros de actas | `actas.consultar` |
| `/backoffice/actas/{acta}` | Detalle: ciclo de vida, custodia, imágenes, capturas (enmascaradas por ceguedad), incidencias | `actas.consultar` |
| `/backoffice/acopio` | Recepción CATD (acta del catálogo o fuera de catálogo) | `acopio.ejecutar` |
| `/backoffice/actas/{acta}/imagen` | Alta de imagen (SHA-256, fuera del webroot) / visor controlado | `acopio.ejecutar` / `actas.consultar` |
| `/backoffice/captura` | Cola y formulario de captura redundante (intentos 2/3 ciegos) | `captura.ejecutar` + rol capturista |
| `/backoffice/validacion` | Cola, cotejo con imagen y resolución de discrepancias | `validacion.ejecutar` |
| `/backoffice/incidencias` | Reporte y resolución de incidencias | `actas.consultar` / `acopio.ejecutar` |
| `/backoffice/catalogos/cobertura` | Cobertura territorial (gate D-09, hallazgo CHERÁN) | — |
| `/backoffice/publicacion` | Cortes de publicación, disparo manual, descargas 18.5 y conciliación (Fase 3) | `publicacion.ejecutar` (generar/descargar/conciliar) |

Datos de demostración en desarrollo (solo sintéticos, RD-059):

```bash
php artisan db:seed --class=DemoOperativaSeeder
# 3 casillas demo (2 básicas + 1 especial), 4 opciones GUB, 5 actas esperadas
```

Flujo demostrable end-to-end (Gate 2 / CP-09): acopiar acta → alta de imagen →
captura 1 → captura 2 (ciega, otro capturista) → comparación automática →
contabilización; con discrepancia: tercera captura o paso a validación con
autorización excepcional de coordinación.

### Publicación y API pública (Fase 3 — Gate 3)

Un **corte** ejecuta en una sola transacción: snapshots inmutables de las actas
candidatas (estructura 18.5 + hash SHA-256 sobre JSON canónico) → transición a
`publicada` + evento de custodia → agregados por nivel con regla `CONTABILIZADA=1`
(MR/RP separados en diputaciones: distrito solo MR, entidad MR+RP) → resumen del
corte → paquete 18.5 (CSV con BOM/CRLF, `LEEME.txt`, ZIP con nomenclatura oficial)
→ `publicado` + hash de paquete. La publicación es inmutable (CP-10): toda
corrección exige un nuevo corte.

```bash
php artisan prep:corte --eleccion=GUB      # corte manual (o --todos, --sync)
php artisan prep:conciliar --eleccion=GUB  # conciliación interna CP-07
```

En jornada, el scheduler genera cortes cada 20 min (≥3/hora, PTO) con
`PREP_PROGRAMAR_CORTES=true` (habilitar solo el día de la jornada).

API pública v1 (solo lectura, `throttle:api`, lee exclusivamente de `pub`):

| Endpoint | Contenido |
|---|---|
| `GET /api/v1/elecciones` | Catálogo de elecciones (referencia) |
| `GET /api/v1/elecciones/{clave}/cortes` | Cortes publicados |
| `GET /api/v1/elecciones/{clave}/cortes/{id}/resumen` | Indicadores del resumen 18.5 |
| `GET /api/v1/elecciones/{clave}/resultados` | Agregados (`?nivel=`, `?distrito=`, `?municipio=`, `?corte=`) |
| `GET /api/v1/elecciones/{clave}/actas/{claveActa}` | Snapshot congelado del acta + hash |
| `GET /api/v1/elecciones/{clave}/actas/{claveActa}/imagen` | Imagen verificada contra el hash del snapshot |
| `GET /api/v1/elecciones/{clave}/descargas` · `GET /api/v1/descargas/{id}` | Archivos del paquete con verificación SHA-256 |

Configuración: `PREP_SIMULADO` (marca visible de datos sintéticos en snapshots,
LEEME y CSV — default `true` en desarrollo), `PREP_PUBLICACION_DISK` (`private`,
fuera del webroot) y `PREP_API_CACHE_TTL`.

> **Nota ABIERTO-06:** la estructura interna del 18.5 (columnas dinámicas de
> votos y orden exacto) es **provisional** hasta conseguir el anexo completo del
> RE y ratificarlo contra el formato oficial (CP-11). La nomenclatura de ZIP y
> los campos núcleo siguen el LEEME del paquete de prueba.

### Portal público (Fase 4 — Gate 4)

Portal de resultados para ciudadanía, partidos y prensa. **Regla de oro: lee
exclusivamente de `pub`** (snapshots congelados, agregados, cortes y archivos)
más el catálogo de referencia y los objetos verificados de la API pública;
nunca consulta `oltp` (RD-065/D-10) — lo que se muestra es exactamente lo
publicado y sellado con hash.

| Ruta | Contenido |
|---|---|
| `/portal` | Portada: elecciones activas, último corte, indicadores del resumen |
| `/portal/elecciones/{clave}/resultados` | Resultados por cargo con filtros (`?corte=`, `?nivel=`, `?distrito=`, `?municipio=`); URL compartible; en diputaciones muestra distrito (MR) y entidad (MR+RP) por separado (CP-04) |
| `/portal/elecciones/{clave}/actas` | Actas publicadas con búsqueda por clave; **"Tu Sección"**: búsqueda por casilla |
| `/portal/elecciones/{clave}/actas/{claveActa}` | Detalle: snapshot congelado, hashes SHA-256 y visor de la acta digitalizada (API pública con verificación de hash) |
| `/portal/elecciones/{clave}/cortes` | Historial versionado de cortes con fecha/hora y hash de paquete |
| `/portal/guia` | Guía de lectura (reglas CONTABILIZADA=1, MR/RP, truncamiento), descargas 18.5 y verificación de hashes |

Características transversales: modo claro/oscuro (preferencia del sistema +
toggle), diseño móvil, accesibilidad básica WCAG (landmarks, skip-link,
contraste, `caption`/`scope` en tablas), marca `[SIMULADO]` visible en todas
las páginas cuando `PREP_SIMULADO=true` (RD-059), rate limiting (RD-073) y
cabeceras de seguridad en todas las respuestas (RD-074).

> **Pendientes Fase 5/6:** mapas (Leaflet/MapLibre) — requieren cartografía
> oficial de distritos/municipios (los catálogos del repo son sintéticos);
> CSP completa — requiere inventario de assets/hashes Vite-Flux; OpenAPI de la
> API pública — pendiente de ratificar el contrato con difusores.
>
> **Nota de interfaz:** portal y backoffice se implementan con controladores +
> Blade (mismo criterio que Fase 2/3, por riesgo de resolución de componentes
> Livewire en el ambiente de desarrollo); la especificación contempla Livewire
> para las vistas reactivas — se valorará su adopción incremental en Fase 5/6.

### Integraciones y pruebas (Fase 5 — Gate 5)

Ingesta segura de imágenes de acta desde PREP Casilla / CRID / equipos CATD
(módulo `Integraciones`, §4.9 de la especificación):

```bash
# Emitir token de servicio (ability `ingesta`, expiración, responsable — RD-056).
# El token se muestra UNA sola vez; entregar por canal seguro.
php artisan prep:token-servicio "PREP Casilla producción" --dias=365

# Ingesta (el servidor recalcula hash SHA-256 y MIME real con finfo):
curl -X POST https://<host>/api/ingesta/imagenes \
  -H "Authorization: Bearer <token>" -H "Accept: application/json" \
  -d '{"clave_acta":"...","origen":"PREP_Casilla","mime":"image/png",
       "hash_sha256":"<sha256 del contenido>","imagen_base64":"<contenido>"}'
```

Controles: validación en servidor con allowlist de orígenes (RD-011), rechazo
si el hash no verifica (RD-070), idempotencia por (acta, hash) — el reenvío no
duplica —, rate limiting por token (RD-073), custodia `digitalizacion` y
auditoría `ingesta.imagen`. Las llamadas **salientes** a CRID/PREP Casilla
esperan ratificación de RoE (A10/SSRF).

Pruebas: `IngestaTest` (11 casos — aceptación §4.9), `SeguridadTest` (baseline
ASVS L2 parcial: CSRF estructural, separación de funciones, MFA, perfiles
inactivos, cabeceras, rate limit, errores sin filtración), `FlujoEndToEndTest`
(ciclo completo hasta portal/API) y script de carga `tests/load/jornada.k6.js`
(ejecución pendiente en ambiente QA IEM). Detalle:
[`docs/INFORME_PRUEBAS_FASE5.md`](docs/INFORME_PRUEBAS_FASE5.md) y estado de
hallazgos [`docs/HALLAZGOS_ESTADO.md`](docs/HALLAZGOS_ESTADO.md).

### Simulacros y operación (Fase 6 — Gate 6)

Ensayo autónomo del ciclo completo y operación de jornada (módulos
`Simulacion` y `Operacion`, §4.10/§4.11):

```bash
# Simulacro con datos sintéticos deterministas [SIMULADO] (RD-059/RD-063):
php artisan simulacion:generar --eleccion=GUB --municipios=5   # datos + ZIP de referencia
php artisan simulacion:corte  --eleccion=GUB                   # corte + conciliación interna
php artisan simulacion:conciliar --eleccion=GUB                # conciliación externa (CP-07)
php artisan simulacion:cargar --archivo=simulacion/REFERENCIA_GUB_….zip --eleccion=GUB

# Operación: salud, integridad y tokens.
php artisan sistema:salud              # 0 ok / 1 degradado / 2 crítico (--json)
php artisan prep:verificar-hashes --muestra=200
php artisan sanctum:prune-expired
```

Todo método de escritura de simulación exige `PREP_SIMULADO=true` y marca los
datos con `[SIMULADO]` visible (nombres, observaciones, LEEME, columna CSV).
El dashboard de jornada vive en `/backoffice/salud` (permiso
`operacion.monitoreo`). Procedimientos de jornada, respaldo + restauración
verificada, rotación de tokens e incidentes:
[`docs/RUNBOOK.md`](docs/RUNBOOK.md). Detalle de pruebas:
[`docs/INFORME_PRUEBAS_FASE6.md`](docs/INFORME_PRUEBAS_FASE6.md).

### Estabilización y salida a producción (Fase 7 — Gate 7)

Preparación del go/no-go y de la operación de jornada:

```bash
# Ensayo general sobre la réplica de producción (veredicto por paso, exit 0/1):
php artisan prep:ensayo-general --eleccion=GUB
```

Documentos del gate:
[`docs/CHECKLIST_GO_NOGO.md`](docs/CHECKLIST_GO_NOGO.md) (criterios y firmas),
[`docs/PLAN_GUARDIA.md`](docs/PLAN_GUARDIA.md) (turnos, escalamiento,
comunicación) y [`docs/CONGELAMIENTO.md`](docs/CONGELAMIENTO.md) (código,
datos/catálogos, configuración, réplica y rollback). El código queda
congelado en la etiqueta `gate7-rc1`.

### Cierre de publicación y post-mortem (Fase 8)

```bash
# Cierre formal (exige conciliación + hashes del paquete; archiva el
# historial como `cerrado`; audita publicacion.cierre):
php artisan prep:cierre --eleccion=GUB

# Pre-informe de jornada (métricas operativas; insumo del post-mortem):
php artisan prep:informe-jornada --guardar
```

Tras el cierre, `prep:corte` rechaza cortes nuevos para la elección (guard
sobre auditoría); la reapertura requiere acuerdo del Consejo General y queda
fuera del sistema. Procedimiento completo: `docs/RUNBOOK.md` §3.3.

### Interfaz de usuario — Flux UI (free + Pro)

Toda la aplicación usa **Flux UI** (`livewire/flux` + `livewire/flux-pro`,
componentes Livewire/Alpine sobre Tailwind 4; `livewire/blaze` optimiza los
componentes Blade en compilación).

**Backoffice** (shell autenticado):

- Layout `x-layouts::app` → `flux:sidebar` con **navegación por grupos y
  permisos** (Operación PREP, Publicación, Público) + `flux:main`.
- Componentes free: `card`, `heading`/`subheading`, `text`, `badge`,
  `callout` (flash y banners `[SIMULADO]`), `button`, `input`, `select`,
  `textarea`, `radio.group`, `table` (+`columns`/`rows`/`cell`), `pagination`,
  `link`, `dropdown`/`menu` (menú de usuario).
- Componente Pro: **`flux:timeline`** para la cadena de custodia del acta
  (eventos append-only con hash encadenado).
- Formularios POST/GET clásicos (controladores): `flux:input`/`select`
  renderizan HTML nativo con `name` — sin Livewire en el ciclo operativo.
- Partial compartido `backoffice/partials/estado-acta` (badge por estado de
  la máquina de estados) y `backoffice/partials/flash` (callouts).

**Portal público**: conserva su shell propio (banner `[SIMULADO]`, toggle de
tema, skip-link) y usa solo componentes de **display** de Flux (`heading`
con `level`, `card`, `badge`, `button`, `link`, `table`, `text`,
`pagination`) — no carga `@fluxScripts`, por lo que ningún componente
interactivo (dropdown/modal/select-JS) debe usarse ahí. La accesibilidad del
Gate 4 se preserva: `caption`/`th scope` en tablas y jerarquía de headings.

**Iconos**: subset de Heroicons empaquetado con Flux — verificar que el
nombre exista en `vendor/livewire/flux/stubs/resources/views/flux/icon/`
(`clipboard-check` y `heart-pulse` NO existen; usar
`clipboard-document-check` y `shield-check`).

**Caché y UI**: portal y API v1 cachean modelos; el store `database`/`redis`
exige la whitelist `serializable_classes` de `config/cache.php` (ver
§Seguridad y datos) o devuelven `__PHP_Incomplete_Class` en cada acierto.

**Candidates Pro para el futuro**: `flux:chart` (dashboard — requiere
controlador de datos), `flux:date-picker` (filtros), `flux:kanban` (colas),
`flux:command` (búsqueda rápida).

## Calidad y pruebas

```bash
composer test          # limpia config + Pint + PHPStan + PHPUnit (suite completa)
composer lint          # formatea con Laravel Pint
composer lint:check    # verifica formato sin modificar
composer types:check   # análisis estático con PHPStan/Larastan
php artisan test       # solo pruebas
```

El pipeline CI (obligatorio por PR según RD-036) debe mantener en verde:
pruebas, SAST (CodeQL), escaneo de dependencias, secret scanning y análisis estático.

---

## Reglas de negocio críticas (resumen)

- **Captura redundante ciega:** intento 1; intento 2 por otra persona sin ver la
  primera; si discrepan, intento 3 sin acceso a los anteriores; si 2 y 3 coinciden
  concluye, si no pasa a Validación.
- **Publicación inmutable:** un acta publicada no se modifica; toda corrección es
  un nuevo corte versionado (enforcement por trigger en BD).
- **Contabilización:** `CONTABILIZADA=1` solo para actas válidas; las que exceden
  lista nominal o están totalmente ilegibles se capturan y publican pero no suman.
- **MR/RP:** votos de mayoría relativa y representación proporcional siempre
  separados; RP solo en casillas especiales.
- **Porcentajes:** truncados a 4 decimales, nunca redondeados.
- **Participación ciudadana:** calculada sobre la lista nominal de actas
  contabilizadas.
- **Cortes:** ≥3 actualizaciones por hora con fecha/hora, versión y hash.
- **Cadena de custodia:** `oltp.eventos_trazabilidad` append-only; auditoría
  inmutable (`seg.auditoria`).
- **Catálogos completos:** 113 municipios (incluye CHERÁN ID 24); la publicación
  se bloquea si la cobertura territorial es inconsistente (D-09).

## Cronograma y gates

| Fase | Periodo | Gate |
|---|---|---|
| 0. Descubrimiento y arranque | 28-dic-2026 – 15-ene-2027 | Gate 0 (alcance y arquitectura) |
| 1. Base técnica y catálogos | 18-ene – 5-feb-2027 | Gate 1 |
| 2. Núcleo operativo PREP | 8-feb – 26-feb-2027 | Gate 2 |
| 3. Pipeline de publicación | 1-mar – 19-mar-2027 | Gate 3 |
| 4. Portal público | 22-mar – 9-abr-2027 | Gate 4 |
| 5. Integración y pruebas | 12-abr – 30-abr-2027 | Gate 5 |
| 6. Simulacros y pentest | 3-may – 21-may-2027 | Gate 6 |
| 7. Estabilización / freeze | 24-may – 4-jun-2027 | Gate 7 (go/no-go) |
| 8. Operación de jornada | 6-jun – 13-jun-2027 | Cierre |

## Seguridad y datos

- Marco: **OWASP ASVS Nivel 2 + OWASP Top 10 + NIST SSDF**; MFA obligatorio en
  roles críticos; separación de funciones captura/verificación/validación/publicación.
- **Datos reales solo en infraestructura IEM** (producción); los entornos de
  desarrollo del tercero usan exclusivamente datos sintéticos (RD-059/060).
- Todo dato publicado lleva hash SHA-256 verificable; bitácoras append-only.
- **Caché con whitelist de clases** (`config/cache.php → serializable_classes`):
  el default seguro de Laravel 13 desactiva la deserialización de clases
  (anti gadget-chain si se filtra `APP_KEY`); se autorizan explícitamente solo
  los modelos de datos que cachean el portal y la API v1 (más colecciones y
  fechas). Sin esto, el store `database`/`redis` devuelve
  `__PHP_Incomplete_Class` en cada acierto de caché. Regresión cubierta por
  `CacheSerializationTest`.
- Control de versiones: **Git Flow clásico** (`main`, `develop`, `feature/*`,
  `release/*`, `hotfix/*`), ramas protegidas y commits/tags firmados (RD-019…028).

## Casos de prueba obligatorios

Los casos **CP-01…CP-12** (derivados de la auditoría del prototipo, ver plan
§6.2) son obligatorios y cubren: conteo de actas por elección, cobertura municipal
(CHERÁN), votos acumulados de gubernatura, MR/RP, ventajas territoriales,
truncamiento de porcentajes, conciliación de totales CSV vs pantalla,
contabilización, captura redundante, publicación inmutable, Formato 18.5 y
seguridad/continuidad.

---

*Proyecto desarrollado para el Instituto Electoral de Michoacán. Toda regla,
hallazgo y decisión pendiente está documentada en `AGENTS/`; las excepciones a las
reglas de desarrollo requieren aprobación escrita del IEM (RD-008).*