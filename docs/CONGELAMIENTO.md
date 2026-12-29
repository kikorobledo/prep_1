# Congelamiento y réplica de producción — Fase 7

Procedimiento de congelamiento **código, datos/catálogos y configuración**
para el Gate 7 (go/no-go) y la reproducción del ambiente en la **réplica de
producción** (ensayo general). Complementa `docs/CHECKLIST_GO_NOGO.md` y
`docs/RUNBOOK.md`.

---

## 1. Congelamiento de código

1. **Etiqueta de congelación:** `gate7-rc1` (commit estable con suite verde:
   Pint + PHPStan nivel 7 + PHPUnit).
2. A partir del tag: **solo correcciones críticas** (seguridad o datos),
   cada una con PR obligatorio (RD-036), CI en verde y aprobación de
   Coordinación de Informática + Seguridad. Prohibido: nuevas funcionalidades,
   refactorizaciones, cambios de esquema no planificados.
3. Cada corrección post-congelamiento: nueva entrada en el acta del Gate 7
   (qué, por qué, riesgo, pruebas) + reetiqueta `gate7-rcN` si aplica.
4. Release notes: `CHANGELOG`/tags en el repo; evidencia de CI adjunta.

## 2. Congelamiento de datos y catálogos

1. **Carga oficial (D-2):** catálogos territoriales vía ETL
   `php artisan catalog:import` desde fuentes IEM/INE (nunca desde los CSV de
   prueba del tercero, RD-059/RD-063).
2. **Registro de evidencia:** calcular y archivar SHA-256 de cada CSV
   oficial cargado (`sha256sum *.csv > manifest_sha256.txt`) + fecha,
   responsable y batch de importación (auditoría `catalogo.importar`).
3. **Congelación:** a partir de la carga verificada, los catálogos no cambian;
   toda corrección exige **nueva versión versionada** con auditoría y
   re-registro del manifest (los datos publicados son inmutables, CP-10).
4. **Cobertura:** `CoberturaService` debe dar OK para CHERÁN (H-02/ABIERTO-01)
   antes de cualquier corte.
5. **Datos sintéticos:** `SIM-*`/`[SIMULADO]` existen solo en ambientes de
   simulacro; en producción `PREP_SIMULADO=false` y sin actas `SIM-*`.

## 3. Congelamiento de configuración (producción)

Checklist del `.env` de producción (fuente: `.env.example`):

| Variable | Valor producción | Nota |
|---|---|---|
| `APP_DEBUG` | `false` | nunca filtrar stack (RD-077) |
| `PREP_SIMULADO` | `false` | **obligatorio**; desactiva simulacros y quita marcas de demo |
| `PREP_PROGRAMAR_CORTES` | `false` → `true` solo jornada | con acuerdo del Consejo General |
| `PREP_PUBLICACION_DISK` | disk privado fuera del webroot | RD-015 |
| `CACHE_STORE` | `database` o `redis` | **conservar la whitelist `serializable_classes` de `config/cache.php`**: sin ella el store devuelve `__PHP_Incomplete_Class` en cada acierto de caché y portal/API v1 fallan (500) desde la segunda petición |
| Secretos (`APP_KEY`, DB, tokens) | vault institucional | nunca en repo ni en logs |
| `SESSION_*`, `CACHE_*`, `QUEUE_*` | stores internos IEM | con respaldos |

Cambios de configuración post-congelamiento: como corrección crítica (§1).

## 4. Réplica de producción (ensayo general, D-2/D-1)

1. **Dump** de producción: `mysqldump --single-transaction` (+ binarios) o
   snapshot de infraestructura IEM.
2. **Restauración** en ambiente aislado de réplica (nunca sobre producción).
3. **Verificación de la réplica:**
   ```bash
   php artisan migrate:status                 # sin pendientes
   php artisan sistema:salud                  # global OK (triggers/vistas/disco)
   php artisan prep:verificar-hashes --muestra=200
   ```
   Comprobación manual adicional: abrir portal y API pública **dos veces**
   (primer request = miss de caché, segundo = acierto) — ambas deben responder
   200; un 500 en el acierto indica que falta la whitelist
   `serializable_classes` (`config/cache.php`).
4. **Ensayo general automatizado** (ciclo completo con veredicto):
   ```bash
   php artisan prep:ensayo-general --eleccion=GUB
   ```
   Pasos: salud → datos/referencia → corte → conciliación interna →
   conciliación externa (CP-07) → hashes → salud final. Exit 0 = apto.
5. **Evidencia:** guardar salida (terminal/CI) como anexo del acta Gate 7
   (RD-003). Repetir en D-1 sobre la réplica definitiva.

## 5. Plan de reversión (rollback)

- **Código:** revertir al tag anterior (`gate7-rc(N-1)`) + CI verde; las
  correcciones de datos se documentan igual que en §1.
- **Datos:** restauración del respaldo verificado (RUNBOOK §5); la
  publicación ya emitida **no se edita**: corrección = nuevo corte (CP-10).
- **Configuración:** versionar cambios de `.env` en vault con historial.

## 6. Criterios de salida del congelamiento

- Suite verde en el tag de congelación.
- Checklist go/no-go sin ❌; pendientes 🔧/⏳ con fecha y responsable.
- Réplica verificada + ensayo general OK (exit 0) en D-1.
- Plan de guardia firmado y respaldos verificados.
