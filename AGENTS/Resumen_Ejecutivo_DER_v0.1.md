# Resumen ejecutivo — Modelo de datos PREP 2027 (DER v0.1)

**Para:** Gate 0 — DEOE / Coordinación de Informática / COTAPREP (15-ene-2027)
**Documento base:** `DER_BaseDatos_PREP_v0.1.md` + `ddl_prep_2027_v0.1.sql`
**Fecha:** 28-dic-2026 · **Estado:** borrador para validación (no congelado)

---

## 1. Qué se entregó

Modelo entidad-relación completo y **DDL ejecutable en PostgreSQL 16+** del sistema web del PREP, construido sobre tres fuentes verificadas: el **PTO** (03-dic-2026), los **CSV/LEEME del prototipo** (`PREP/`) y la **auditoría v3.0** (hallazgos H-01…H-10 y DB-01…DB-06).

- **33 tablas** en 4 esquemas: `cat` (catálogos), `seg` (seguridad), `oltp` (captura/operación), `pub` (publicación inmutable).
- **14 tipos enumerados** con valores normalizados (estados del acta, modalidades, tipos de casilla,MR/RP, eventos de custodia).
- **Reglas del PTO codificadas en la base:** captura redundante ciegas (trigger que impide repetir capturista), RP solo en casillas especiales, inmutabilidad de publicación y auditoría (bloquea UPDATE/DELETE), motivos de no contabilización ("excede lista nominal", "todos ilegibles").
- **Validación estructural completada** (0 referencias colgantes); pendiente ejecución en servidor QA.
- Atiende directamente el hallazgo **DB-03** de la auditoría (entrega de DER/DDL).

## 2. Decisiones de diseño clave

| # | Decisión | Beneficio |
|---|---|---|
| 1 | Casillas independientes de la elección; la elección entra por actas esperadas | Un solo catálogo territorial (los 3 CSV de prueba son idénticos) |
| 2 | Publicación separada de captura: el portal lee solo de `pub` (snapshots inmutables por corte) | El portal sigue operativo si falla la captura; corrección = nuevo corte, nunca edición |
| 3 | MR y RP en columnas explícitas + C_CS/S_CS derivados | Elimina la ambigüedad detectada en el prototipo (DB-02) |
| 4 | Hash SHA-256 por imagen real + trazabilidad append-only encadenable | Cadena de custodia electoral (DB-05) |
| 5 | Vistas de cobertura territorial como gate previo a cada corte | Impide repetir el hallazgo CHERÁN (H-02/DB-01) |
| 6 | Actas fuera de catálogo registrables y publicables con tratamiento separado | Cumple plan §2.2 y CP-08 |

## 3. Lo que se debe resolver en el Gate 0 (bloquea congelar el modelo)

| ID | Pregunta | Responsable |
|---|---|---|
| ABIERTO-01 | ¿Cherán (ID 24) integra el universo municipal o se excluye justificadamente? | DEOE / COTAPREP |
| ABIERTO-02 | Ratificar semántica de totales C_CS/S_CS por elección y modalidad | DEOE / Informática |
| ABIERTO-03 | Formalizar criterio de truncamiento a 4 decimales con ejemplos | DEOE / COTAPREP |
| ABIERTO-04 | Confirmar valores oficiales de ESTADO_ACTA / COTEJADA / MODALIDAD (RE Anexo 13/18.5) | DEOE |
| ABIERTO-05 | Validar catálogo de mesas especiales sin sección | Informática / DEOE |
| ABIERTO-06 | Conseguir el RE del INE vigente (el expediente solo tiene extractos) | Secretaría Técnica |
| ABIERTO-07 | ¿Modalidad es atributo de la casilla o de la acta esperada? | Informática |

## 4. Trazabilidad con la auditoría

Cubiertos: **DB-01…DB-06** (cobertura, semántica de totales, DER/DDL, mesas especiales, hash por imagen, diccionario de datos) y criterios de prueba **CP-08, CP-09, CP-10, CP-11** del plan. Los hallazgos editorales (H-03, H-05, H-07) son de la capa de presentación y se atienden en Fase 4 (portal).

## 5. Siguientes pasos

1. **Ejecutar el DDL en QA** y revisión de la Coordinación de Informática (antes del 15-ene).
2. Resolver los 7 puntos [ABIERTO] en el Gate 0.
3. Cargar catálogos oficiales (municipios 1–113 completos, casillas, actas esperadas, opciones) — nunca desde CSV de prueba.
4. Congelar modelo **v1.0** al cerrar Gate 0 → habilita Fase 1 (esquema definitivo + importadores).

---
*Elaborado como entregable de Fase 0 del Plan de desarrollo del sistema web PREP (COTAPREP 2026–2027, IEM).*
