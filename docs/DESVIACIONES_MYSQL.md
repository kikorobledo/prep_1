# Desviaciones del DDL PostgreSQL → MySQL 8.4 (desarrollo)

**Documento de trazabilidad RD-008/RD-009** — toda desviación del stack ratificado
(Laravel 13 · PHP 8.6+ · Livewire 4 · Tailwind 4 · **PostgreSQL 16** · Redis) requiere
autorización escrita del IEM y registro en bitácora.

**Decisión de desarrollo (28-dic-2026):** el ambiente local de desarrollo usa
**MySQL 8.4** porque es el único SGBD disponible en el servidor de desarrollo; el
plan §3.1 lo contempla como alternativa ("PostgreSQL 16 o MySQL 8/MariaDB según
estándar institucional"). **La meta de producción/QA/simulacros sigue siendo
PostgreSQL 16+** con el `AGENTS/ddl_prep_2027_v0.1.sql` original. Las migraciones
Laravel de este repositorio son la adaptación ejecutable a MySQL; el DDL PostgreSQL
permanece como especificación normativa del modelo.

**Pendiente de aprobación formal:** Coordinación de Informática IEM (Gate 0).

---

## 1. Mapeo de construcciones

| PostgreSQL (DDL v0.1) | MySQL 8.4 (migraciones Laravel) | Motivo |
|---|---|---|
| Esquemas `cat`, `seg`, `oltp`, `pub` | Prefijos de tabla: `cat_*`, `seg_*`, `oltp_*`, `pub_*` | MySQL no tiene esquemas dentro de una BD; un esquema ≈ una BD, pero Laravel monolito usa una sola conexión. Los prefijos preservan la separación lógica y las vistas/triggers referencian los mismos nombres lógicos. |
| `JSONB` | `JSON` | MySQL no tiene JSONB; el tipo JSON de MySQL es binario y indexable (JSON_TABLE, generated columns). |
| `TIMESTAMPTZ` | `TIMESTAMP` | MySQL no tiene tipo con zona horaria; Laravel convierte a UTC (config `app.timezone=UTC`). |
| `INET` | `VARCHAR(45)` | MySQL no tiene tipo inet; 45 caracteres cubre IPv6. |
| `CREATE TYPE ... AS ENUM` + uso en columnas | Columnas `ENUM` nativas de MySQL | Equivalencia directa; los valores coinciden 1:1 con el DDL. |
| `SERIAL` / `BIGSERIAL` | `INT UNSIGNED AUTO_INCREMENT` / `BIGINT UNSIGNED` | Equivalencia; FKs tipadas de forma consistente. |
| `cat.entidades.id SMALLINT` con ids explícitos | `SMALLINT UNSIGNED` PK sin AUTO_INCREMENT | Fiel al DDL (ids oficiales del CSV). |
| `UNIQUE NULLS NOT DISTINCT (...)` en `cat.opciones_voto` | Columnas generadas `id_distrito_nn`/`id_municipio_nn` (`COALESCE(col,0)` STORED) + índice único | MySQL no soporta NULLS NOT DISTINCT; las columnas generadas materializan la unicidad con NULLs. |
| `CHECK (hash ~ '^[0-9a-f]{64}$')` | `CHECK (REGEXP_LIKE(col, '^[0-9a-f]{64}$'))` | Sintaxis de regex de MySQL 8.0.16+. |
| `CHECK` restantes | `ALTER TABLE ... ADD CONSTRAINT ... CHECK` (SQL crudo en las migraciones) | MySQL 8.4 aplica CHECK; Laravel Blueprint no expone builder para CHECK. |
| `BEFORE UPDATE OF col1, col2` (triggers) | `BEFORE UPDATE` (todos los UPDATE) | MySQL no soporta `UPDATE OF`; el trigger evalúa las condiciones en su cuerpo. |
| `CREATE OR REPLACE VIEW` | `DROP VIEW IF EXISTS` + `CREATE VIEW` | MySQL no tiene CREATE OR REPLACE VIEW. |
| Trigger `f_set_updated_at` en `oltp.actas` | Omitido (Eloquent `timestamps()`) | Duplicaría la responsabilidad; Eloquent ya mantiene `updated_at`. El trigger PostgreSQL de producción lo conserva. |
| `RAISE EXCEPTION` en funciones plpgsql | `SIGNAL SQLSTATE '45000'` en triggers | Sintaxis MySQL. |
| Triggers con `BEGIN...END` y `IF` | Idénticos (compatibles) | Creados vía `DB::unprepared`; MySQL los acepta como sentencia única. |

## 2. Triggers implementados (equivalentes al DDL §6)

| Trigger | Tabla(s) | Regla |
|---|---|---|
| `*_no_update` / `*_no_delete` | `seg_auditoria`, `oltp_eventos_trazabilidad`, `pub_actas_publicadas`, `pub_archivos_publicados` | Inmutabilidad (RD-006/RD-071, D-07, CP-10). Doble guard: modelo Eloquent (LogicException) + trigger (última línea). |
| `cat_actas_esperadas_rp_solo_especiales_{i,u}` | `cat_actas_esperadas` | RP solo en casillas especiales (PTO/LEEME). |
| `oltp_actas_rp_solo_especiales_{i,u}` | `oltp_actas` | Ídem. |
| `oltp_capturas_reglas_{i,u}` | `oltp_capturas` | Ceguedad (intentos 2/3) + capturista distinto por intento (CP-09). |

Requiere `log_bin_trust_function_creators=1` (habilitado con `SET PERSIST` en el
servidor de desarrollo porque binary logging está activo y el usuario de la app
no tiene SUPER). **En producción (PostgreSQL) no aplica.**

## 3. Vistas de control (equivalentes al DDL §7)

`v_municipios_sin_casillas`, `v_cobertura_territorial`, `v_actas_por_publicar`,
`v_actas_fuera_catalogo_view` — mismas definiciones lógicas, con nombres de tabla
prefijados.

## 4. Autenticación: puente `users` ↔ `seg_usuarios`

El DDL define `seg.usuarios` **sin columnas de credenciales** (username,
nombre_completo, email, mfa_habilitado, activo, created_at). La autenticación
(Fortify: contraseña, 2FA, passkeys) vive en la tabla `users` del starter kit.

Adaptación: `seg_usuarios` es un **perfil operativo 1:1** sobre `users`
(`user_id` UNIQUE FK). El dominio transaccional (`oltp_capturas.usuario_id`,
`oltp_validaciones`, `oltp_incidencias`, `seg_sesiones`, `seg_usuario_rol`)
referencia `seg_usuarios.id`, fiel al DER. `App\Models\User::segUsuario()`
expone el perfil.

**Implicación:** los roles/permisos del PREP (RD-005, separación de funciones) se
resuelven sobre `seg_usuarios`; el login sobre `users`. Pendiente de ratificar en
Gate 0 con Informática IEM (afecta a ABIERTO-04 y al modelo `seg`).

## 5. Correcciones al DDL borrador detectadas en desarrollo

| # | Hallazgo | Acción |
|---|---|---|
| DEV-01 | `cat.entidades.clave VARCHAR(2)` no admite `'MIC'` (3 chars) usado por la propia semilla del DDL §8. | Columna ampliada a `VARCHAR(10)` en la migración. **Confirmar con DEOE** el ancho oficial (Formato 18.10). |
| DEV-02 | `ck_fuera_catalogo_coherente` solo admite `acta_esperada_id NULL` con estado `esperada` o `fuera_catalogo`; una acta fuera de catálogo **no podría transitar** `acopiada → digitalizada → …` sin violar el CHECK. | Se implementó el CHECK textual del DDL. **Pendiente de validación institucional (candidato ABIERTO-08):** el CHECK debería permitir la transición de actas fuera de catálogo o el estado `fuera_catalogo` debería ser transitorio. |
| DEV-03 | El DDL no fue ejecutado contra servidor (nota propio del documento, DB-03). | Ejecutado vía migraciones sobre MySQL 8.4.13 (BD `prep2027` y `prep2027_test`); 33 tablas, 14 triggers y 4 vistas verificados. La validación contra PostgreSQL 16 queda para el ambiente QA IEM. |

## 6. Ambientes de base de datos

| BD | Uso | Usuario |
|---|---|---|
| `prep2027` | Desarrollo local | `prep` (`.env`) |
| `prep2027_test` | Pruebas (phpunit.xml) | `prep` |

Datos de pruebas: **exclusivamente sintéticos** (RD-059/RD-063). Los catálogos
oficiales (113 municipios, casillas, listas nominales) solo se cargan en QA /
simulacros / producción IEM.