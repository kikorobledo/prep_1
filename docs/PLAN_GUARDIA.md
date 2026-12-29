# Plan de guardia — jornada electoral PREP

**Fase 7 (§Gate 7) / Fase 8 (operación de jornada).** Cobertura de monitoreo,
respuesta a incidentes y comunicación durante la preparación, la jornada y el
cierre de publicación. Los nombres/contactos institucionales se completan en
la firma del plan (placeholders `<...>`).

> Herramientas: `sistema:salud` (exit 0/1/2, `--json`), dashboard
> `/backoffice/salud`, `/backoffice/publicacion`, módulo Incidencias y
> `docs/RUNBOOK.md` (procedimientos completos).

---

## 1. Roles

| Rol | Responsabilidades | Perfil |
|---|---|---|
| **Responsable de operación** | Decide pausas/reintentos; firma reportes de jornada; enlace con el Consejo | Coordinación de Operación PREP |
| **Guardia SRE** | Monitoreo continuo, `sistema:salud`, cortes, disco/caché, primera respuesta | DevOps/SRE |
| **Guardia BD (DBA)** | Conexión, locks, respaldos, restauración de emergencia | Coordinación de Informática |
| **Guardia de seguridad** | Tokens, intentos de acceso anómalos, incidentes de integridad | Seguridad de la Información |
| **Enlace con terceros** | PREP Casilla / CRID / CATD: ingesta, incidencias de transmisión | Coordinación + `<-contacto IEM>` |
| **Comunicación** | Reportes periódicos y notas a medios (canal institucional) | `<vocería>` |

Regla de oro: **quien detecta, reporta; quien opera, ejecuta; quien decide,
firma.** Toda acción sobre publicación se registra (auditoría RD-003).

## 2. Cronograma de turnos

Horas de referencia; ajustar al horario oficial del PREP 2027 (jornada 6-jun).

| Ventana | Turno | Guardia | Actividades |
|---|---|---|---|
| D-2 (4-jun) | Preparación | SRE + DBA | Carga ETL catálogos oficiales, congelamiento (`docs/CONGELAMIENTO.md`), réplica de producción, `prep:ensayo-general` ✓ |
| D-1 (5-jun) | Verificación | SRE + DBA + Seguridad | Checklist RUNBOOK §3.1, respaldo verificado, tokens emitados, plan de guardia firmado |
| Jornada 07:00–14:00 | Pre-abertura | SRE + Enlace | Verificación de servicios, ingesta de imágenes habilitada, monitoreo cada 15 min |
| Jornada 18:00–24:00 | Contabilización Vespertina | Todos | Monitoreo cada 5 min, cortes automáticos, conciliación post-corte, reportes cada 2 h |
| Jornada 00:00–08:00 | Madrugada | SRE + DBA + Seguridad | Monitoreo cada 5–10 min, relevos cada 4 h, reportes cada 2 h |
| Cierre (7-jun) | Cierre de publicación | Responsable + SRE | Último corte conciliado, respaldo post-jornada, `PREP_PROGRAMAR_CORTES=false`, poda de tokens, pre-informe post-mortem (Fase 8) |

## 3. Monitoreo

- **Continuo:** `sistema:salud --json` vía cron externo/monitoreo institucional
  (alerta si exit ≠ 0); dashboard `/backoffice/salud` en pantalla del centro.
- **Cada 5 min en conteo:** estado global, último corte por elección,
  integridad de hashes, disco, cola.
- **Cada corte:** `prep:conciliar` (interna, CP-07); ante diferencia:
  RUNBOOK §7 (no editar pub; nuevo corte tras corregir origen).
- **Ingesta:** vigilar 401/403/429 (token/rate limit) y errores 5xx.

## 4. Escalamiento

| severidad | criterio | respuesta |
|---|---|---|
| **Crítico** | `sistema:salud`=2, pérdida/corrupción de objetos, caía de BD, acceso anómalo confirmado | inmediata: Guardia SRE + Responsable + Seguridad; RUNBOOK §7 |
| **Degradado** | estado=1, conciliación con diferencia, ingesta intermitente | ≤15 min: Guardia SRE diagnostica; escalar si no resuelve |
| **Menor** | advertencias operativas (tokens por podar, etc.) | bitácora de jornada; remediar en ventana |

Escalación: Guardia SRE → Responsable de operación → Coordinación de
Informática → COTAPREP (`<matriz de contactos IEM>`).

## 5. Comunicación

- Canal único de guardia: `<canal institucional>`; reportes cada 2 h en
  conteo (plantilla: estado global, cortes publicados, incidencias,
  próximos pasos).
- Incidentes: registrar en el módulo **Incidencias** del backoffice +
  bitácora de jornada; notas externas solo por vocería.

## 6. Accesos y herramientas

- Acceso mínimo necesario + MFA (RD-054); cuentas de servicio nominales
  (RD-056), nunca compartidas.
- Tokens de ingesta: emitidos D-1, con expiración; rotación inmediata ante
  sospecha (RUNBOOK §6).
- Prohibido en jornada: cambios de código, migraciones no planificadas,
  edición de publicación (inmutable, CP-10).

## 7. Cierre (Fase 8)

1. Verificación del último corte + paquete 18.5 (hashes cotejados).
2. Respaldo post-jornada resguardado.
3. Deshabilitar scheduler de cortes y podar tokens.
4. Pre-informe post-mortem: métricas de jornada (cortes, incidencias,
   tiempos de respuesta) para el informe final de Fase 8.
