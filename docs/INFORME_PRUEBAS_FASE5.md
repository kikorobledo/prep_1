# Informe de pruebas funcionales — Fase 5 (Gate 5)

**Proyecto:** Sistema Web del PREP — Michoacán 2026–2027 (IEM · COTAPREP)
**Fase:** 5 — Integración y pruebas funcionales (12–30 abr 2027 en cronograma; desarrollo: dic-2026)
**Alcance este corte:** módulo Integraciones (ingesta segura §4.9), pruebas E2E del
ciclo completo, baseline de seguridad (ASVS L2 parcial), script de carga y
seguimiento de hallazgos H/DB.

> **Ambiente:** desarrollo local (Laravel 13 / PHP 8.5 / MySQL 8.4), datos
> exclusivamente sintéticos etiquetados `[SIMULADO]` (RD-059/RD-063). Las
> pruebas que requieren ambiente IEM (carga con k6, E2E con navegador,
> accesibilidad automatizada, pentest, PostgreSQL 16) quedan enlistadas como
> pendientes trazables — no se sustituyen por evidencia local.

---

## 1. Integraciones (ingesta PREP Casilla / CRID / CATD)

Implementación (`app/Modules/Integraciones/`):

- **Endpoint:** `POST /api/ingesta/imagenes` — imágenes + metadatos en JSON
  (base64), con `auth:sanctum` (token de servicio), ability mínima `ingesta`
  y expiración (RD-056), rate limiting por token `throttle:ingesta` (RD-073).
- **Validación en servidor** (RD-011): `IngestaImagenRequest` con esquema
  explícito — clave de acta existente, origen en allowlist
  (`config/prep.php: prep.ingesta.origenes_permitidos`), MIME declarado en
  allowlist, hash hex-64, base64 estricto y tamaño máximo.
- **Integridad (RD-070):** el servidor recalcula SHA-256 del contenido y el
  MIME real con `finfo` — **la imagen se rechaza (422) si el hash declarado no
  verifica** o el MIME real no es imagen permitida.
- **Idempotencia:** reenvío del mismo contenido (acta, hash) o versión
  explícita repetida → `200 duplicado_ignorado` sin duplicar filas.
- **Cadena de custodia:** evento `digitalizacion` por imagen; auditoría
  `ingesta.imagen`; el acta acopiada transita a `digitalizada`.
- **Tokens de servicio:** `php artisan prep:token-servicio "Nombre" --dias=N`
  — el token se muestra una sola vez; cuenta de servicio dedicada con
  contraseña aleatoria no utilizable (sin login humano).
- **Llamadas salientes** (consultas a CRID/PREP Casilla): **no implementadas**
  hasta ratificar las RoE de integración (A10/SSRF: solo endpoints con
  allowlist; pendiente Gate 5 con Informática IEM).

**Aceptación del módulo (§4.9) — verificada por `tests/Feature/IngestaTest` (11 casos):**

| Criterio | Prueba |
|---|---|
| Ingerea idempotente (reenvío no duplica) | `test_reenvio_del_mismo_contenido_es_idempotente`, `test_version_explicita_ya_existente_es_idempotente` |
| Imagen rechazada si hash no verifica | `test_hash_que_no_verifica_es_rechazado` |
| Solo orígenes autorizados | `test_origen_fuera_de_allowlist_es_rechazado` |
| Token con ability mínima y expiración | `test_token_sin_ability_ingesta_es_403`, `test_token_expirado_es_401`, `test_sin_token_es_401` |
| Validación de servidor (MIME real, acta existente) | `test_mime_falso_es_rechazado_por_finfo`, `test_acta_inexistente_es_rechazada` |
| Rate limiting | `test_endpoint_tiene_rate_limit` |
| Registro correcto (imagen, custodia, estado) | `test_ingesta_valida_registra_imagen_y_digitaliza` |

## 2. Pruebas E2E del ciclo completo

`tests/Feature/FlujoEndToEndTest` (2 casos):

1. **Ciclo de un acta:** acopio → digitalización con imagen (hash SHA-256,
   fuera del webroot) → captura redundante coincidente → contabilización
   automática → corte de publicación → **conciliación interna en verde** →
   portal público y API pública muestran exactamente lo contabilizado (55
   votos, participación 12.3595% truncada) → imagen y descarga del ZIP con
   hash verificado.
2. **Ingesta → portal:** token de servicio ingresa imagen PREP_Casilla →
   corte la publica → el snapshot congela ruta/hash de la imagen → API la
   sirve verificando el hash.

Los tramos operativos (acopio, captura HTTP, validación) están cubiertos a su
nivel por las pruebas de Fase 2/3; el E2E verifica la **integración entre
módulos** y la integridad del dato en cada salto.

## 3. Baseline de seguridad (ASVS L2 parcial — cierre completo en Fase 6)

`tests/Feature/SeguridadTest` (8 casos) + controles previos:

| Control | Estado | Evidencia |
|---|---|---|
| CSRF en rutas de estado | ✅ estructural | `PreventRequestForgery` en el grupo `web` (la verificación conductiva se omite en PHPUnit por diseño del framework) |
| Separación de funciones | ✅ | capturista↛validación, validador↛captura (403) |
| MFA roles críticos | ✅ | redirección a segundo factor sin 2FA confirmado (RD-054) |
| Perfiles inactivos | ✅ | bloqueo 403 (RD-057) |
| Cabeceras de seguridad | ✅ | `SecurityHeaders` global: nosniff, X-Frame-Options, Referrer-Policy, Permissions-Policy (RD-074); CSP completa pendiente (inventario Vite/Flux) |
| Rate limiting | ✅ | API pública 60/min, ingesta 30/min por token (RD-073) |
| Errores sin filtración | ✅ | con `APP_DEBUG=false` (obligatorio en producción/QA) los 404 JSON/HTML no incluyen traza ni rutas (RD-077) |
| Inmutabilidad de publicación | ✅ | trigger + guards (Fase 3, CP-10) |
| Hashes verificables | ✅ | imágenes, snapshots, archivos y paquetes (RD-070/CP-11) |
| Pentest autorizado + DAST | ⏳ Fase 6 | RD-088 (H-10) |

## 4. Pruebas de carga

Script `tests/load/jornada.k6.js` (k6 ≥ 0.50): tres escenarios — portal
público con rampa de picos al publicarse cortes, difusores API sostenidos e
ingesta CATD bajo el rate limit. Thresholds: error < 1%, p(95) < 800 ms.

**Pendiente de ejecución en ambiente QA IEM** (no hay k6 ni ambiente de escala
en desarrollo; contra producción solo con autorización escrita, RD-088/090).

## 5. Suite completa

```
composer test   →  Pint ✓ · PHPStan (nivel 7) 0 errores ✓ · PHPUnit 169/169 ✓
```

Distribución: Fase 1 (catálogos/identidad/auditoría), Fase 2 (núcleo
operativo), Fase 3 (publicación/18.5/API), Fase 4 (portal), Fase 5 (ingesta/
seguridad/E2E). Datos 100% sintéticos en todo momento (RD-059).

## 6. Pendientes trazables para Gate 5/6 (ambiente IEM)

| Pendiente | Responsable sugerido | Gate |
|---|---|---|
| Ejecutar k6 en QA con catálogos reales y cortar cada 20 min | Informática IEM | 5 |
| E2E con navegador (Playwright): portal + backoffice + PREP Casilla simulado | Tercero/QA | 5 |
| Accesibilidad automatizada (axe/WCAG 2.2 AA) + navegación por teclado | Tercero/QA | 5 |
| RoE de integración y llamadas salientes CRID/PREP Casilla (allowlist SSRF) | DEOE/Informática | 5 |
| Pentest autorizado + DAST (cierra H-10/CP-12) | Seguridad IEM | 6 |
| Cotejo H-01/H-08/H-09 con informe v3.0 (documento externo) | Secretaría Técnica | 5 |
| Ejecución del DDL PostgreSQL 16 en QA (DB-03) | Informática IEM | 5 |
| CSV de referencia del prototipo para conciliación externa (CP-07) | Secretaría Técnica | 5 |

---

*Evidencia: repositorio en `main`, suite `composer test` en verde al momento de
este informe. Ver también `docs/HALLAZGOS_ESTADO.md` (estado H/DB/CP) y
`docs/DESVIACIONES_MYSQL.md` (trazabilidad RD-008/009).*