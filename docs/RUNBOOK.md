# RUNBOOK operativo — PREP Michoacán 2027

**Fase 6 (§4.11 Operación — Gate 6).** Manual de operación, monitoreo y respuesta
a incidentes del sistema de publicación de resultados del PREP.

> Audiencia: DevOps/SRE, Coordinación de Operación PREP y turnos de jornada.
> Todo dato de ejemplo es `[SIMULADO]`; los procedimientos aplica igual en
> producción con datos oficiales.

---

## 1. Roles y accesos

| Rol | Permisos clave | Uso del runbook |
|---|---|---|
| `devops_sre` | `operacion.monitoreo`, `auditoria.consultar` | Monitoreo, salud, hashes, tokens |
| `coordinacion_operacion` | + `publicacion.ejecutar/autorizar` | Cortes manuales, jornada |
| `admin_sistema` | todos | Provisionamiento, rotación de tokens |

- El dashboard de salud vive en **`/backoffice/salud`** (permiso
  `operacion.monitoreo`; denegación por defecto, RD-005/RD-068).
- MFA exigido a roles críticos (RD-054/RD-067).

## 2. Salud del sistema

Fuente única: `App\Modules\Operacion\Services\SaludService::diagnostico()`.

```bash
php artisan sistema:salud          # tabla legible
php artisan sistema:salud --json   # para scrapeo/alertas externas
```

**Códigos de salida:** `0` = ok · `1` = degradado · `2` = crítico
(explotables por cron/monitoreo institucional).

| Check | Qué verifica | Estado crítico si… |
|---|---|---|
| `base_de_datos` | conexión + versión | sin conexión |
| `migraciones` | esquema al día | hay pendientes |
| `inmutabilidad_bd` | triggers (14) y vistas (4) de la migración 100004 | faltan objetos (CP-10/RD-070 comprometidos) |
| `almacenamiento_privado` | escritura en disk `private` (fuera del webroot, RD-015) | sin escritura |
| `cache` | sondeo ida/yuelva del store configurado | no responde |
| `cola` | conector configurado | informativo |
| `tokens_servicio` | tokens Sanctum expirados sin podar | >100 (degradado) |
| `integridad_hashes` | muestra de 5 objetos SHA-256 | cualquier diferencia |

**Frecuencia recomendada:** en jornada, cada 5–15 min (cron externo o
monitoreo institucional); fuera de jornada, diaria.

## 3. Jornada electoral (día D)

### 3.1 Checklist previo (D-1)

1. `php artisan migrate:status` — sin pendientes.
2. `php artisan sistema:salud` — global `OK`.
3. `php artisan prep:verificar-hashes --muestra=200` — 0 diferencias.
4. Respaldo completo verificado (sección 5).
5. Cortes programados habilitados SOLO con acuerdo del Consejo General:
   `PREP_PROGRAMAR_CORTES=true` (scheduler cada 20 min ⇒ ≥3 cortes/hora, PTO).
6. Tokens de ingesta vigentes emitados y con expiración (RD-056):
   `php artisan prep:token-servicio` — compartir por canal seguro, nunca en repo.

### 3.2 Durante la jornada

- Monitoreo: `/backoffice/salud` + `sistema:salud --json` cada 5–15 min.
- Cortes: el scheduler los genera automáticamente; verificación manual en
  `/backoffice/publicacion` (estado `publicado`, hash de paquete).
- Conciliación: `php artisan prep:conciliar` (interna, CP-07) tras cada corte
  sospechoso. **La publicación es inmutable (CP-10): una corrección exige un
  nuevo corte versionado, nunca editar el existente.**
- Ingesta de imágenes: vigilar rate limiting (RD-073) y errores 401/403
  (token revocado/expirado → reemitir, sección 6).

### 3.3 Cierre de publicación (Fase 8)

1. Último corte conciliado: `php artisan prep:conciliar` ✓.
2. **Cierre formal:** `php artisan prep:cierre --eleccion=GUB` — exige
   conciliación interna del corte final (CP-07), verifica los hashes del
   paquete (RD-070), marca `cerrado` el historial de versiones, conserva el
   corte final `publicado` (portal/API lo siguen sirviendo como resultado
   definitivo) y registra `publicacion.cierre` en auditoría (RD-006). Tras el
   cierre, `prep:corte` rechaza cortes nuevos para esa elección (guard sobre
   auditoría); reabrir exige acuerdo del Consejo General y queda fuera del
   sistema.
3. **Pre-informe de jornada** (insumo del post-mortem de Fase 8):
   `php artisan prep:informe-jornada --guardar` — cortes y estado de
   publicación, actas por tratamiento, resumen del corte final, imágenes,
   incidencias e integridad global de hashes; se guarda en
   `storage/app/private/informes/` (evidencia RD-003).
4. Paquetes 18.5 descargados y hashes cotejados con `X-Archivo-Hash`.
5. `PREP_PROGRAMAR_CORTES=false` (deshabilita scheduler de cortes).
6. Podar tokens: `php artisan sanctum:prune-expired --hours=24`.
7. Respaldo post-jornada + resguardo de evidencia (RD-003).

## 4. Tareas programadas (scheduler)

| Tarea | Frecuencia | Propósito |
|---|---|---|
| `prep:corte --todos` | cada 20 min **solo con** `PREP_PROGRAMAR_CORTES=true` | ≥3 cortes/hora en jornada (PTO) |
| `sanctum:prune-expired --hours=24` | semanal (lun 04:00) | poda de tokens vencidos |
| `prep:verificar-hashes --muestra=200` | mensual (día 6, 03:00) | integridad SHA-256 (RD-070); **en jornada: diaria** |

## 5. Respaldos y restauración

- **Responsabilidad de infraestructura** (IEM): dump lógico diario de MySQL
  (`mysqldump --single-transaction`) + binarios; retención según política
  institucional. Este runbook documenta el procedimiento de verificación.
- **Verificación de restauración (evidencia Gate 6):**
  1. Restaurar el dump en un ambiente aislado (nunca sobre producción).
  2. `php artisan migrate:status` — sin pendientes.
  3. `php artisan sistema:salud` — global `OK` (incluye triggers/vistas).
  4. `php artisan prep:verificar-hashes --muestra=50` — 0 diferencias.
  5. Conciliación de muestra: `php artisan prep:conciliar` — CONCILIA ✓.
- La ejecución efectiva de la restauración en el ambiente IEM queda trazada
  como pendiente externo (sección 8).

## 6. Tokens de servicio (ingesta)

```bash
php artisan prep:token-servicio        # emite token con ability + expiración
php artisan sanctum:prune-expired      # poda vencidos
```

- Ability requerida por la ingesta: `ingesta` (RD-056).
- **Rotación:** ante sospecha de filtración, revocar de inmediato
  (`DELETE FROM personal_access_tokens WHERE ...` vía DBA o `sanctum:prune-expired`),
  emitir nuevo y notificar al operador de PREP Casilla.
- Los tokens nunca se versionan en el repo ni se mandan por canales no seguros.

## 7. Incidentes comunes

| Síntoma | Diagnóstico | Acción |
|---|---|---|
| `sistema:salud` = 2 por `inmutabilidad_bd` | triggers/vistas faltan (migración parcial o alteración) | NO publicar; restaurar objetos desde migración 100004 en ambiente controlado; escalar a Seguridad |
| `integridad_hashes` / `prep:verificar-hashes` con diferencias | objeto alterado o perdido |aislar el objeto, cotejar contra `hash_paquete` del corte, abrir incidente; la publicación es inmutable: corregir con nuevo corte si aplica|
| Corte no genera | cobertura territorial incompleta (gate D-09/H-02) o sin actas contabilizadas | revisar `/backoffice/catalogos/cobertura`; el gate es intencional |
| Conciliación falla tras corte | bug o dato inconsistente en oltp | NO editar pub; recalcular origen y generar nuevo corte; escalar con evidencia |
| Ingesta responde 401/403 | token expirado/revocado o ability incorrecta | reemitir token (sección 6) |
| Disco `private` sin escritura | espacio/permisos | liberar espacio; verificar montaje fuera del webroot (RD-015) |
| Portal/API v1 da 500 solo en peticiones repetidas | acierto de caché con clases no autorizadas (`__PHP_Incomplete_Class`) | verificar `serializable_classes` en `config/cache.php` (whitelist de modelos cacheados) y `php artisan cache:clear`; no poner `false` ni `true` |

Toda incidencia operativa se registra en el módulo Incidencias del backoffice
(y en la bitácora de jornada) con trazabilidad de auditoría (RD-003).

## 8. Simulacros (ensayo del ciclo completo)

Herramientas de Fase 6 para ensayar sin depender de los paquetes del prototipo
(`PREP/*.zip` no están en el repo). **Requieren `PREP_SIMULADO=true`**
(RD-059/RD-063); todo dato generado lleva marca `[SIMULADO]` visible.

```bash
php artisan simulacion:generar --eleccion=GUB --municipios=5   # datos + referencia
php artisan simulacion:corte  --eleccion=GUB                   # corte + conciliación interna
php artisan simulacion:conciliar --eleccion=GUB                # conciliación externa (CP-07)
php artisan simulacion:cargar --archivo=simulacion/REFERENCIA_GUB_....zip --eleccion=GUB
```

- Datos deterministas (RD-003): mismos parámetros ⇒ mismos totales.
- El paquete de referencia (ZIP con `ACTAS.csv` + `LEEME.txt`) sirve como
  "CSV de referencia" de la conciliación externa.
- **Ensayo general (Gate 7):** `php artisan prep:ensayo-general --eleccion=GUB`
  recorre salud → datos → corte → conciliaciones interna/externa → hashes con
  veredicto por paso (exit 0 = apto). Se ejecuta en la réplica de producción
  (D-2/D-1); ver `docs/CONGELAMIENTO.md` §4.
- En el ambiente de desarrollo queda un simulacro marcado `SIM-GUB-*` como
  evidencia; en producción de jornada estos comandos están vedados por rol.

## 9. Pendientes externos trazables (ambiente IEM)

- Pentest autorizado y pruebas de carga k6 en QA (RD-088) — cierre de H-10.
- Integración de alertas con herramienta institucional (Prometheus/Grafana o
  equivalente) y Sentry: los puntos de salida ya existen
  (`sistema:salud --json`, códigos de salida, `report()` en logs).
- Ejecución efectiva de restauración de respaldo en infraestructura IEM
  (procedimiento verificado en sección 5).
- UAT con COTAPREP (/Gate 6) y DDL PostgreSQL (hoy MySQL 8.4 en desarrollo,
  `docs/DESVIACIONES_MYSQL.md`).
