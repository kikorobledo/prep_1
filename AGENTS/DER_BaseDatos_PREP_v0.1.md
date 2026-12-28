# Diagrama Entidad-Relación — Base de datos del sistema web PREP Michoacán 2027

**Versión:** v0.1 — **BORRADOR PARA VALIDACIÓN** (no congelar; ver decisiones abiertas)
**Fecha:** 28 de diciembre de 2026 · **Fase:** 0 del Plan de desarrollo (Gate 0: 15-ene-2027)
**Motor destino:** PostgreSQL 16+ · **DDL ejecutable:** `ddl_prep_2027_v0.1.sql` (misma carpeta)
**Proyecto:** Sistema web del PREP — COTAPREP 2026–2027, Instituto Electoral de Michoacán

**Fuentes del modelo:**
- PTO: `261203 Proyecto Proceso Tecnico Operativo_03_12_2026.docx` (flujos, estados, reglas de contabilización, captura redundante).
- Modelo de salida: `LEEME.txt` + CSV de `PREP/20270606_2200_PREP_MICH.zip` y `20270606_2200_CATALOGO_MICH.zip`.
- Auditoría prototipo v3.0: `PREP/261212_Informe_PREP_2027_Auditoria_Estructural_Relacional_Integrada.docx` (H-01…H-10, DB-01…DB-06, modelo conceptual §10.5).
- `Plan_desarrollo_sistema_web_PREP.md` (§3.2 separación lectura/escritura, §4 modelo inicial).

> **Nota de validación:** el DDL fue verificado estructuralmente (integridad de referencias, enums,
> transacciones) pero **no ejecutado contra un servidor PostgreSQL** en este entorno. Primer paso
> en el ambiente QA: `psql -d prep2027_qa -f ddl_prep_2027_v0.1.sql` y revisión por la Coordinación
> de Informática antes del Gate 0 (esto atiende directamente el hallazgo **DB-03**).

---

## 1. Decisiones abiertas (bloquean el congelado del modelo)

| ID | Decisión pendiente | Responsable sugerido | Afecta en el modelo |
|---|---|---|---|
| **ABIERTO-01** | Regla de cobertura **CHERÁN (ID 24)**: ¿incluye o no el universo municipal? Catálogo oficial completo 1–113 | DEOE / COTAPREP (H-02, DB-01) | `cat.municipios`, vista `v_cobertura_territorial`, gate de publicación |
| **ABIERTO-02** | Semántica exacta de `TOTAL_VOTOS_C_CS` / `TOTAL_VOTOS_S_CS` por elección y modalidad ("excluye especiales" ≠ "solo MR") | DEOE / Informática (DB-02) | `pub.resumenes_corte` (columnas MR/RP explícitas ya resuelven la ambigüedad; falta ratificar) |
| **ABIERTO-03** | Criterio de **truncamiento** a 4 decimales (no redondeo), con ejemplos reproducibles | DEOE / COTAPREP (H-06) | Tipo `NUMERIC(x,4)` ya definido; el criterio se aplica en el ETL de publicación |
| **ABIERTO-04** | Valores oficiales de `ESTADO_ACTA`, `COTEJADA` y `MODALIDAD` conforme al RE/Formato 18.5 | DEOE (norma oficial INE) | Enums `cat.modalidad`, `oltp.estado_acta`, tabla `cat.mapeo_estados_exportacion` (semilla provisional) |
| **ABIERTO-05** | Catálogo de **mesas especiales** sin sección y claves foráneas lógicas | Informática / DEOE (DB-04) | `cat.casillas` (tipo `M`) + `cat.modalidades` — diseño implementado, falta validación |
| **ABIERTO-06** | Conseguir el **RE del INE vigente** (Anexo 13 y 18.5 completos); el expediente solo tiene extractos | Secretaría Técnica | Validaciones de formato de salida (ETL y CP-11) |
| **ABIERTO-07** | ¿La `MODALIDAD` es atributo de la **casilla** o de la **acta esperada**? (el CSV de casillas de prueba no incluye la columna) | Informática | `cat.casillas.modalidad` (diseño actual: por casilla) |

---

## 2. Decisiones de diseño

| ID | Decisión | Justificación |
|---|---|---|
| **D-01** | Las **casillas son independientes de la elección**; la elección entra por `cat.actas_esperadas` (casilla × elección × tipo MR/RP). | Los tres CSV de casillas del paquete de prueba son idénticos registro a registro (auditoría §10.7). Evita triplicar el catálogo territorial. |
| **D-02** | `modalidad` vive en `cat.casillas` (asunción). | [ABIERTO-07] El LEEME indica modalidad "según el catálogo"; el catálogo de prueba no trae la columna. |
| **D-03** | `oltp.actas.acta_esperada_id` es **NULLABLE**: actas **fuera de catálogo** se registran con `estado='fuera_catalogo'`, `ubicacion_descriptiva` JSONB y se publican con tratamiento separado. | Plan §2.2 y CP-08; la auditoría exige no presumir el universo de Cherán sin validación. |
| **D-04** | `oltp.capturas.datos` es **JSONB** (votos normalizados por `opcion_id`, con letra y número). | El catálogo de candidaturas cambia por elección/territorio; el contrato inmutable es el snapshot de publicación, no la tabla de captura. |
| **D-05** | `pub.resumenes_corte` almacena **MR y RP en columnas explícitas** y deriva `C_CS`/`S_CS` para compatibilidad 18.5. | Resuelve la ambigüedad DB-02 sin perder el formato oficial de exportación. |
| **D-06** | **Hash SHA-256 por imagen real** (`oltp.actas_imagenes.hash_sha256`) + `eventos_trazabilidad` append-only con hash encadenable. | DB-05: en el prototipo todas las imágenes de una elección compartían un único hash; en producción se requiere identidad individual por acta. |
| **D-07** | **Inmutabilidad por trigger** en `pub.actas_publicadas`, `pub.archivos_publicados`, `seg.auditoria` y `oltp.eventos_trazabilidad` (bloquea UPDATE/DELETE). | PTO: "una vez realizado lo anterior no se podrá modificar la información"; CP-10. Toda corrección = nuevo corte versionado. |
| **D-08** | Una sola tabla de custodia `oltp.eventos_trazabilidad` sustituye `bitacora_acopio`, `movimientos_catd` y `empaquetado` (mapeo por tipo de evento). | El plan §4.2 las listaba separadas; unificar evita inconsistencias y facilita la auditoría de la cadena. |
| **D-09** | **Vistas de cobertura** (`v_municipios_sin_casillas`, `v_cobertura_territorial`) como gate previo a publicación: bloquear cortes con catálogos inconsistentes. | Plan §4.1 ("bloquear publicaciones con catálogos inconsistentes"); previene repetición del hallazgo CHERÁN. |
| **D-10** | Cuatro esquemas: `cat` (catálogos), `seg` (seguridad), `oltp` (captura/operación), `pub` (publicación). El portal/API público lee **solo** `pub`. | Plan §3.2: separar lectura pública de escritura transaccional; el portal sigue funcionando si falla la escritura. |
| **D-11** | Porcentajes como `NUMERIC(6,4)`/`NUMERIC(7,4)`; el **truncamiento** (no redondeo) se aplica en el ETL de publicación y debe documentarse con ejemplos. | [ABIERTO-03/H-06]; el CSV de prueba muestra 4 decimales truncados (p. ej. 13.8137). |
| **D-12** | `NO_REGISTRADAS` y `NULOS` **no son opciones de voto**: son campos fijos del acta (como en el CSV 18.5) y viven en `capturas.datos` / snapshots. | Consistencia con el Formato 18.5 y con los totales de conciliación (117,385 = partidos+independientes+no registradas+nulos). |

---

## 3. Arquitectura de esquemas

```text
┌─────────────────────────────────────────────────────────────────────┐
│  cat  (catálogos)          seg (seguridad)                          │
│  municipios, distritos,    usuarios, roles, permisos,               │
│  secciones, casillas,      sesiones, auditoría (inmutable)          │
│  modalidades, elecciones,                                             │
│  partidos, opciones_voto,  oltp (núcleo transaccional)              │
│  actas_esperadas,          actas, imágenes, capturas (1-3 ciegas),  │
│  mapeo_estados_export      comparaciones, validaciones,             │
│                            incidencias, eventos_trazabilidad        │
├─────────────────────────────────────────────────────────────────────┤
│        ETL de publicación (cortes ≥3/hora, agregados, 18.5)         │
├─────────────────────────────────────────────────────────────────────┤
│  pub (publicación inmutable)                                        │
│  cortes_publicacion, resumenes_corte, actas_publicadas (snapshot),  │
│  resultados_agregados, archivos_publicados (ZIP/CSV/LEEME + hash)   │
└─────────────────────────────────────────────────────────────────────┘
   Portal público y API pública  ←  leen EXCLUSIVAMENTE de pub
```

---

## 4. Diagramas Entidad-Relación (Mermaid)

### 4.1 Catálogos territoriales y políticos (`cat`)

```mermaid
erDiagram
    ENTIDADES ||--o{ MUNICIPIOS : "agrupa"
    ENTIDADES ||--o{ DISTRITOS_LOCALES : "agrupa"
    ENTIDADES ||--o{ SECCIONES : "agrupa"
    DISTRITOS_LOCALES |o--o{ SECCIONES : "puede contener"
    MUNICIPIOS |o--o{ SECCIONES : "puede contener"
    ENTIDADES ||--o{ CASILLAS : "ubica"
    DISTRITOS_LOCALES |o--o{ CASILLAS : "asigna"
    MUNICIPIOS |o--o{ CASILLAS : "asigna"
    SECCIONES |o--o{ CASILLAS : "contiene"
    TIPOS_CASILLA ||--o{ CASILLAS : "clasifica"
    MODALIDADES ||--o{ CASILLAS : "define"
    ELECCIONES ||--o{ OPCIONES_VOTO : "tiene opciones"
    OPCIONES_VOTO ||--o{ OPCION_PARTIDOS : "se compone"
    PARTIDOS ||--o{ OPCION_PARTIDOS : "integra"
    MUNICIPIOS |o--o{ OPCIONES_VOTO : "territorio municipio"
    DISTRITOS_LOCALES |o--o{ OPCIONES_VOTO : "territorio distrito"
    ENTIDADES ||--o{ ACTAS_ESPERADAS : "programa"
    CASILLAS ||--o{ ACTAS_ESPERADAS : "espera acta en"
    TIPOS_ACTA ||--o{ ACTAS_ESPERADAS : "tipo MR o RP"
```

### 4.2 Núcleo electoral transaccional (`oltp`)

```mermaid
erDiagram
    ELECCIONES ||--o{ ACTAS : "de la elección"
    ACTAS_ESPERADAS |o--o{ ACTAS : "materializa (NULL = fuera de catálogo)"
    CASILLAS |o--o{ ACTAS : "ocurre en"
    ACTAS ||--o{ ACTAS_IMAGENES : "imagen con hash SHA-256"
    ACTAS ||--o{ CAPTURAS : "intentos 1 a 3"
    USUARIOS ||--o{ CAPTURAS : "ejecuta"
    ACTAS ||--o{ COMPARACIONES : "resultado"
    CAPTURAS ||--o{ COMPARACIONES : "captura A"
    CAPTURAS ||--o{ COMPARACIONES : "captura B"
    ACTAS ||--o{ VALIDACIONES : "resuelve discrepancias"
    USUARIOS ||--o{ VALIDACIONES : "valida y autoriza"
    ACTAS |o--o{ INCIDENCIAS : "puede generar"
    ACTAS ||--o{ EVENTOS_TRAZABILIDAD : "cadena de custodia"
    ACTAS_IMAGENES |o--o{ EVENTOS_TRAZABILIDAD : "evento de imagen"
```

### 4.3 Publicación y seguridad (`pub`, `seg`)

```mermaid
erDiagram
    ELECCIONES ||--o{ CORTES_PUBLICACION : "cortes (>=3 por hora)"
    CORTES_PUBLICACION ||--|| RESUMENES_CORTE : "1 a 1"
    CORTES_PUBLICACION ||--o{ ACTAS_PUBLICADAS : "congela snapshot"
    ACTAS ||--o{ ACTAS_PUBLICADAS : "datos inmutables"
    CORTES_PUBLICACION ||--o{ RESULTADOS_AGGREGADOS : "agregados por nivel"
    OPCIONES_VOTO |o--o{ RESULTADOS_AGGREGADOS : "por opción (NULL = control)"
    CORTES_PUBLICACION ||--o{ ARCHIVOS_PUBLICADOS : "ZIP, CSV, LEEME, hashes"
    USUARIOS ||--o{ SESIONES : "abre"
    USUARIOS ||--o{ USUARIO_ROL : "asignación"
    ROLES ||--o{ USUARIO_ROL : "asignación"
    ROLES ||--o{ ROL_PERMISO : "permite"
    PERMISOS ||--o{ ROL_PERMISO : "permite"
    USUARIOS ||--o{ AUDITORIA : "genera (inmutable)"
```

### 4.4 Máquina de estados del acta

```mermaid
stateDiagram-v2
    [*] --> esperada
    esperada --> acopiada : recepción en CATD (bitácora 24h)
    acopiada --> digitalizada : imagen registrada con hash
    digitalizada --> capturada_1 : primera captura
    capturada_1 --> capturada_2 : segunda captura (ciega, otro capturista)
    capturada_2 --> verificada : capturas 1 y 2 coinciden
    capturada_2 --> capturada_3 : discrepancia → tercera captura (ciega)
    capturada_3 --> verificada : capturas 2 y 3 coinciden
    capturada_3 --> en_validacion : discrepancia persistente → Área de Validación
    en_validacion --> contabilizada : resolución favorable
    en_validacion --> no_contabilizada : resolución desfavorable
    esperada --> fuera_catalogo : unidad no esperada (se captura y publica aparte)
    contabilizada --> publicada : corte de publicación (automático)
    no_contabilizada --> publicada : corte (excede lista nominal / todos ilegibles: no suma)
    fuera_catalogo --> publicada : corte (tratamiento separado)
    publicada --> empaquetada : empaquetado 18.5
    empaquetada --> archivada : cierre y archivo
    archivada --> [*]
```

**Reglas (PTO + plan §4.4):** no se retrocede desde `publicada`; toda transición queda en
`eventos_trazabilidad`; capturas 2 y 3 son ciegas y de capturista distinto (trigger
`oltp.f_ck_captura`); la publicación de datos e imagen es atómica por acta; un acta no
contabilizada se publica pero no suma agregados.

---

## 5. Diccionario de datos

Convenciones: **PK** clave primaria · **FK** clave foránea · **UK** único · `TZ` = `TIMESTAMPTZ`.
Nulo: `–` = NOT NULL, `○` = nullable.

### 5.1 Esquema `cat` — catálogos

#### cat.entidades
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SMALLINT | – | PK, >0 | ID_ENTIDAD (16 = Michoacán) |
| clave | VARCHAR(2) | – | UK | Clave corta |
| nombre | VARCHAR(120) | – | | Nombre oficial |
| abreviatura | VARCHAR(10) | – | | Formato 18.10 |

#### cat.municipios
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | Surrogado |
| entidad_id | SMALLINT | – | FK entidades | |
| numero | SMALLINT | – | UK(entidad,numero), 1–999 | **ID_MUNICIPIO oficial** (1–113 en Michoacán) |
| clave | VARCHAR(5) | ○ | | |
| nombre | VARCHAR(120) | – | | |

> [ABIERTO-01] El catálogo oficial debe cargarse **completo** (incluido ID 24 CHERÁN o su
> exclusión justificada) y validarse con `cat.v_municipios_sin_casillas` = vacío antes de publicar.

#### cat.distritos_locales
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| entidad_id | SMALLINT | – | FK | |
| numero | SMALLINT | – | UK(entidad,numero) | ID_DISTRITO_LOCAL (1–24 en Michoacán) |
| nombre | VARCHAR(120) | – | | |
| cabecera_municipio_id | INTEGER | ○ | FK municipios | Municipio cabecera |

#### cat.secciones
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| entidad_id | SMALLINT | – | FK | |
| distrito_id | INTEGER | ○ | FK distritos | |
| municipio_id | INTEGER | ○ | FK municipios | |
| numero | SMALLINT | – | UK(entidad,numero) | SECCION del CSV |

#### cat.modalidades
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| clave | cat.modalidad | – | PK | ordinaria, anticipado, extranjero, preventiva [ABIERTO-04] |
| nombre | VARCHAR(60) | – | | |
| requiere_seccion | BOOLEAN | – | default TRUE | FALSE en mesas especiales [ABIERTO-05] |
| requiere_ubicacion | BOOLEAN | – | default TRUE | FALSE en mesas especiales [ABIERTO-05] |
| descripcion | TEXT | ○ | | |

#### cat.tipos_casilla / cat.tipos_acta
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| clave | enum | – | PK | B, C, E, S, M / MR, RP |
| nombre | VARCHAR | – | | |

#### cat.elecciones
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| clave | VARCHAR(20) | – | UK | GUB, DIP_LOC, AYUN |
| nombre / cargo | VARCHAR | – | | |
| incluye_RP | BOOLEAN | – | default FALSE | Solo Diputaciones locales |
| fecha_jornada | DATE | ○ | | 2027-06-06 |
| activa | BOOLEAN | – | default TRUE | |

#### cat.casillas
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| clave_casilla | VARCHAR(20) | – | **UK** | CLAVE_CASILLA (p. ej. 160001B0100) |
| entidad_id | SMALLINT | – | FK | |
| distrito_id | INTEGER | ○ | FK | NULL cuando no corresponde |
| municipio_id | INTEGER | ○ | FK | |
| seccion_id | INTEGER | ○ | FK | NULL en mesas sin sección [DB-04] |
| id_casilla | SMALLINT | – | >0 | ID_CASILLA |
| tipo_casilla | cat.tipo_casilla | – | | B/C/E/S/M |
| ext_contigua | SMALLINT | ○ | >0 | Solo casillas contiguas |
| ubicacion | cat.ubicacion | ○ | | urbana / no_urabana; NULL en mesas |
| lista_nominal | INTEGER | – | ≥0 | LISTA_NOMINAL |
| modalidad | cat.modalidad | – | default ordinaria | [ABIERTO-07] |
| estatus | VARCHAR(20) | – | default 'activa' | |

Checks: mesa (`M`) ⇒ sin sección ni ubicación; contigua (`C`) ⇒ con `ext_contigua`.

#### cat.partidos
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| clave | VARCHAR(10) | – | UK | PAN, PRI, PT, PVEM, PMC, MORENA, PRDM, PAZ, SOMOS |
| nombre / abreviatura | VARCHAR | –/○ | | |

#### cat.opciones_voto
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| election_id | INTEGER | – | FK elecciones | |
| id_candidatura | INTEGER | – | | ID_CANDIDATURA del CSV de candidaturas |
| tipo | cat.tipo_opinion | – | | partido, coalicion, comun, independiente |
| nivel | cat.nivel_territorio | – | | entidad (GUB) / distrito (DIP) / municipio (AYUN) |
| id_distrito / id_municipio | INTEGER | ○ | FK; según nivel | Territorio de la opción |
| nombre | VARCHAR(200) | – | | CANDIDATURA_PROPIETARIA |

UK (NULLS NOT DISTINCT): elección + id_candidatura + distrito + municipio.
`NO_REGISTRADAS` y `NULOS` no son opciones (D-12).

#### cat.opcion_partidos
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| opcion_id | INTEGER | – | PK/FK | Composición N:M (coaliciones y comunes) |
| partido_id | INTEGER | – | PK/FK | |
| orden | SMALLINT | – | default 1 | |

#### cat.actas_esperadas
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| election_id | INTEGER | – | FK | |
| casilla_id | INTEGER | – | FK casillas | |
| tipo_acta | cat.tipo_acta | – | | MR o RP; RP solo en casillas `S` (trigger) |

UK: elección + casilla + tipo_acta. En Diputaciones hay una fila MR y una fila RP por casilla especial.

#### cat.mapeo_estados_exportacion
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| estado_interno | oltp.estado_acta | – | PK | |
| valor_csv | VARCHAR(30) | – | | [ABIERTO-04] provisional |
| visible_publicamente | BOOLEAN | – | default TRUE | |

### 5.2 Esquema `seg` — seguridad

| Tabla | Campos principales | Notas |
|---|---|---|
| **seg.usuarios** | id, username UK, nombre_completo, email ○, mfa_habilitado, activo, created_at | MFA obligatorio para roles críticos (plan §7) |
| **seg.roles** | id, clave UK, nombre | admin_sistema, coordinacion_operacion, coordinacion_validacion, capturista, verificador, validador, devops_sre, seguridad_info, consulta_auditoria |
| **seg.permisos** | id, clave UK, descripcion | Catálogo de permisos finos (Fase 1) |
| **seg.rol_permiso** | rol_id+permiso_id PK | |
| **seg.usuario_rol** | usuario_id+rol_id PK | Separación de funciones por rol |
| **seg.sesiones** | id, usuario_id FK, jti UK, ip INET, user_agent, creada_en, expira_en, revocada_en ○ | |
| **seg.auditoria** | id, usuario_id ○, accion, esquema_tabla, registro_id, datos_antes/despues JSONB, ip, fecha_hora | **Inmutable por trigger**; distinta de la trazabilidad electoral |

### 5.3 Esquema `oltp` — núcleo transaccional

#### oltp.actas
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| election_id | INTEGER | – | FK | GUB / DIP_LOC / AYUN |
| acta_esperada_id | INTEGER | ○ | FK actas_esperadas | **NULL = fuera de catálogo** (D-03) |
| casilla_id | INTEGER | ○ | FK casillas | NULL solo en fuera de catálogo sin unidad |
| ubicacion_descriptiva | JSONB | ○ | | Ubicación capturada a mano (fuera de catálogo) |
| tipo_acta | cat.tipo_acta | – | | MR/RP; trigger RP-solo-especial |
| clave_acta | VARCHAR(40) | – | **UK** | CLAVE_ACTA: elección + tipo + unidad |
| estado | oltp.estado_acta | – | default 'esperada' | Máquina §4.4 |
| origen | oltp.origen_acta | ○ | | CATD, Casilla, PREP_Casilla |
| fecha_acopio | TZ | ○ | | Recepción CATD (formato 24 h, PTO) |
| observaciones | TEXT | ○ | | "Excede lista nominal", "Todos ilegibles y/o sin dato"… |
| contabilizada | BOOLEAN | ○ | NULL hasta validación | Alimenta CONTABILIZADA del 18.5 |
| motivo_no_contabilizacion | enum | ○ | Requerido si contabilizada=FALSE | excede_lista_nominal, todos_ilegibles_sin_dato, otro |
| cotejada | oltp.cotejo | ○ | | SÍ / NO / NULL (COTEJADA del CSV) |
| fecha_publicacion | TZ | ○ | | |
| created_at / updated_at | TZ | – | trigger updated_at | |

#### oltp.actas_imagenes
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| acta_id | BIGINT | – | FK actas | |
| objeto_ruta | VARCHAR(500) | – | | Ruta S3/MinIO |
| hash_sha256 | CHAR(64) | – | CHECK hex 64 | **Hash por imagen real** [DB-05] |
| mime | VARCHAR(50) | – | default image/png | |
| tamano_bytes | BIGINT | – | >0 | |
| ancho_px / alto_px | INTEGER | ○ | | |
| calidad | SMALLINT | ○ | 1–5 | Revisión de calidad en CCV |
| version | INTEGER | – | default 1, UK(acta,version) | Versiones de imagen |
| es_principal | BOOLEAN | – | default FALSE | |
| origen | oltp.origen_acta | – | default CATD | |
| fecha_digitalizacion | TZ | – | default now() | |

#### oltp.capturas
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| acta_id | BIGINT | – | FK | |
| usuario_id | BIGINT | – | FK usuarios | Distinto del intento anterior (trigger) |
| intento | SMALLINT | – | 1–3, UK(acta,intento) | |
| ciega | BOOLEAN | – | TRUE obligatorio en 2 y 3 (trigger) | Sin acceso a capturas previas |
| datos | JSONB | – | | `{"votos":{opcion_id:n},"letra":{…},"numero":{…}}` (D-04) |
| observaciones | TEXT | ○ | | |
| estado | VARCHAR(20) | – | en_proceso/enviada/comparada/anulada | |
| fecha_hora | TZ | – | default now() | |

#### oltp.comparaciones
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| acta_id | BIGINT | – | FK | |
| captura_a_id / captura_b_id | BIGINT | – | FK capturas | Par comparado |
| resultado | enum | – | iguales / diferentes | |
| detalles | JSONB | ○ | | Campos que difieren |
| fecha_hora | TZ | – | | |

Flujo PTO: (1,2) iguale ⇒ verificada; si no (2,3) iguale ⇒ verificada; si no ⇒ en_validacion.

#### oltp.validaciones
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| acta_id | BIGINT | – | FK | |
| validador_id | BIGINT | – | FK usuarios | |
| coordinador_autorizacion_id | BIGINT | ○ | FK usuarios | Autorización excepcional |
| tipificacion | VARCHAR(60) | – | | excede_lista_nominal, todos_ilegibles_sin_dato, divergencia_letra_numero, fuera_catalogo, otra |
| decision | VARCHAR(30) | – | contabilizada / no_contabilizada | |
| resolucion | TEXT | ○ | | |
| fecha_hora | TZ | – | | |

#### oltp.incidencias
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| acta_id | BIGINT | ○ | FK | |
| tipo | enum | – | | paquete_no_entregado, casilla_no_instalada, paquete_sin_bolsa_o_sobre, divergencia_letra_numero, cantidad_solo_letra, cantidad_solo_numero, imagen_danada, otra |
| descripcion | TEXT | – | | |
| evidencia_ruta | VARCHAR(500) | ○ | | |
| estado | VARCHAR(20) | – | abierta/en_proceso/resuelta | |
| reportado_por / resuelta_por | BIGINT | ○ | FK usuarios | |
| fecha_reporte / fecha_resolucion | TZ | –/○ | | |

#### oltp.eventos_trazabilidad (append-only)
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| acta_id | BIGINT | ○ | FK | |
| imagen_id | BIGINT | ○ | FK imágenes | |
| evento | enum | – | | recepcion_catd, movimiento_catd, digitalizacion, acopio, captura_1..3, verificacion_automatica, validacion, autorizacion_coordinador, publicacion, empaquetado, archivo |
| actor_tipo | VARCHAR(20) | – | usuario / sistema | |
| actor_id | BIGINT | ○ | | |
| fecha_hora | TZ | – | default now() | |
| detalle | JSONB | – | default {} | |
| hash_evento | CHAR(64) | ○ | CHECK hex | Encadenamiento opcional de custodia |

Mapeo (D-08): `bitacora_acopio` ⇒ eventos recepcion_catd/acopio/digitalizacion;
`movimientos_catd` ⇒ movimiento_catd; `empaquetado` ⇒ empaquetado/archivo.

### 5.4 Esquema `pub` — publicación (inmutable)

#### pub.cortes_publicacion
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | SERIAL | – | PK | |
| election_id | INTEGER | – | FK | |
| numero_corte | INTEGER | – | >0, UK(elección,número) | |
| etiqueta | VARCHAR(20) | – | UK(elección,etiqueta) | p. ej. `20270606_2200` |
| fecha_hora | TZ | – | UK(elección,fecha_hora) | ≥3 actualizaciones/hora (PTO) |
| estado | enum | – | generando/publicado/cerrado | Cierre por acuerdo del Consejo General |
| hash_paquete | CHAR(64) | ○ | CHECK hex | Hash del paquete |

#### pub.resumenes_corte (1:1 con corte)
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| corte_id | INTEGER | – | PK/FK | |
| actas_esperadas / registradas / fuera_catalogo / capturadas | INTEGER | – | ≥0 | Indicadores del resumen 18.5 |
| porcentaje_capturadas | NUMERIC(6,4) | – | 0–100 | [ABIERTO-03] truncado |
| actas_contabilizadas / no_contabilizadas | INTEGER | – | ≥0 | |
| porcentaje_contabilizadas | NUMERIC(6,4) | – | 0–100 | |
| lista_nominal_actas_contabilizadas | BIGINT | – | ≥0 | Base de participación ciudadana |
| **total_votos_mr / total_votos_rp** | BIGINT | – | ≥0 | **Explícitos (resuelve DB-02)** |
| total_votos_c_cs / total_votos_s_cs | BIGINT | – | ≥0 | Compatibilidad 18.5 (C_CS=MR+RP; S_CS derivado) [ABIERTO-02] |
| porcentaje_participacion | NUMERIC(6,4) | – | 0–100 | Votos / lista nominal actas contabilizadas |

#### pub.actas_publicadas (snapshot inmutable)
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| corte_id | INTEGER | – | FK, UK(corte,acta) | |
| acta_id | BIGINT | – | FK actas | |
| election_id | INTEGER | – | FK | |
| datos_snapshot | JSONB | – | | Fila tal como se publicó (estructura 18.5) |
| hash_snapshot | CHAR(64) | – | CHECK hex | Verificable |
| imagen_hash | CHAR(64) | ○ | CHECK hex | Hash de la imagen publicada |

Trigger bloquea UPDATE/DELETE (CP-10): cualquier corrección ⇒ nuevo corte.

#### pub.resultados_agregados
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| corte_id / election_id | INTEGER | – | FK | |
| nivel | cat.nivel_territorio | – | | entidad, distrito, municipio, seccion, casilla |
| id_distrito / id_municipio | INTEGER | ○ | FK | Territorio del agregado |
| opcion_id | INTEGER | ○ | FK opciones | NULL en filas de control (no registradas, nulos, totales) |
| votos | BIGINT | – | ≥0 | Solo actas contabilizadas (CONTABILIZADA=1) |
| porcentaje | NUMERIC(7,4) | ○ | [ABIERTO-03] truncado a 4 decimales | |
| actas_contabilizadas | INTEGER | – | default 0 | |
| orden | SMALLINT | ○ | | Orden en pantalla |

MR vs MR+RP en Diputaciones (CP-04): sin duplicar votos; el resumen de entidad sí suma MR+RP.

#### pub.archivos_publicados (inmutable)
| Campo | Tipo | Nulo | Reglas | Descripción |
|---|---|---|---|---|
| id | BIGSERIAL | – | PK | |
| corte_id / election_id | INTEGER | – | FK | |
| tipo | VARCHAR(40) | – | | csv_actas, csv_candidaturas, zip, leeme, catalogo_casillas |
| nombre_oficial | VARCHAR(200) | – | UK(corte,nombre) | Nomenclatura 18.5: `20270606_2200_PREP_GUB_MICH.zip` |
| ruta | VARCHAR(500) | – | | |
| hash_sha256 | CHAR(64) | – | CHECK hex | Verificable en descarga |
| tamano_bytes | BIGINT | – | >0 | |
| fecha_publicacion | TZ | – | default now() | |

---

## 6. Tipos enumerados (resumen)

| Tipo | Esquema | Valores |
|---|---|---|
| tipo_casilla | cat | B, C, E, S, M |
| tipo_acta | cat | MR, RP |
| modalidad | cat | ordinaria, anticipado, extranjero, preventiva [ABIERTO-04] |
| ubicacion | cat | urbana, no_urabana |
| tipo_opinion | cat | partido, coalicion, comun, independiente |
| nivel_territorio | cat | entidad, distrito, municipio, seccion, casilla |
| origen_acta | oltp | CATD, Casilla, PREP_Casilla |
| estado_acta | oltp | esperada, acopiada, digitalizada, capturada_1..3, verificada, en_validacion, contabilizada, no_contabilizada, fuera_catalogo, inconsistencia, publicada, empaquetada, archivada |
| motivo_no_contabilizacion | oltp | excede_lista_nominal, todos_ilegibles_sin_dato, otro |
| cotejo | oltp | SI, NO |
| resultado_comparacion | oltp | iguales, diferentes |
| tipo_incidencia | oltp | 8 valores (plan §2.2) |
| evento_traza | oltp | 13 valores (cadena de custodia) |
| estado_corte | pub | generando, publicado, cerrado |

---

## 7. Mapeo estado interno → exportación (provisional)

| estado_interno | valor_csv | visible | Nota |
|---|---|---|---|
| esperada | pendiente | no | Estado interno con cifras en cero (LEEME) |
| acopiada / digitalizada | recibida | sí | ACTAS_REGISTRADAS cuenta "recibida" |
| capturada_1..3, verificada, en_validacion, contabilizada, no_contabilizada, fuera_catalogo, publicada, empaquetada, archivada | capturada | sí | ACTAS_CAPTURADAS cuenta "capturada" |
| inconsistencia | pendiente | no | Provisional |

> **[ABIERTO-04]** Valores confirmados únicamente parcial con LEEME; el mapeo completo debe
> ratificarse contra el Formato 18.5 oficial del RE antes de congelar.

---

## 8. Trazabilidad: hallazgos de auditoría → objetos del modelo

| Hallazgo | Objetos del modelo que lo atienden |
|---|---|
| **H-02 / DB-01** (CHERÁN ID 24, cobertura 113 vs 112) | `cat.municipios` con UK por número oficial; `cat.v_municipios_sin_casillas` y `cat.v_cobertura_territorial` como gate de publicación; [ABIERTO-01] |
| **H-04 / DB-02** (C_CS vs S_CS, MR/RP poco visible) | `pub.resumenes_corte` con `total_votos_mr`/`total_votos_rp` explícitos; [ABIERTO-02] |
| **H-06** (truncamiento 4 decimales sin formalizar) | `NUMERIC(x,4)` en porcentajes; criterio de truncamiento en ETL; [ABIERTO-03] |
| **DB-03** (falta DER/DDL) | Este documento + `ddl_prep_2027_v0.1.sql` |
| **DB-04** (mesas especiales sin relación con catálogo ordinario) | `cat.casillas` tipo `M` + checks; `cat.modalidades` con requiere_seccion/ubicación; trigger RP-solo-especial; [ABIERTO-05] |
| **DB-05** (hash único por elección en el prototipo) | `oltp.actas_imagenes.hash_sha256` por imagen; `pub.actas_publicadas.imagen_hash`; `oltp.eventos_trazabilidad` encadenable |
| **DB-06** (nulabilidad/enumeraciones/tipos sin explicitar) | Este diccionario (§5) + enums (§6) + DDL con CHECKs |
| **CP-08** (contabilización) | `oltp.actas.contabilizada` + `motivo_no_contabilizacion` (CHECK requerido si no contabilizada) |
| **CP-09** (captura redundante) | `oltp.capturas` (UK acta+intento, ceguedad por trigger) + `oltp.comparaciones` |
| **CP-10** (publicación inmutable) | Triggers de inmutabilidad en `pub` + `seg.auditoria` + `oltp.eventos_trazabilidad` |
| **CP-11** (Formato 18.5) | `pub.archivos_publicados.nombre_oficial` + hash; ETL pendiente (Fase 3) |

---

## 9. Cómo aplicar el DDL y siguientes pasos

```bash
# En el ambiente QA (PostgreSQL 16+):
createdb prep2027_qa
psql -d prep2027_qa -f ddl_prep_2027_v0.1.sql
# Verificación rápida:
psql -d prep2027_qa -c "\dt cat.*" -c "\dt oltp.*" -c "\dt pub.*" -c "\dt seg.*"
```

**Estado de verificación del DDL:** validado estructuralmente (33 tablas, 0 FK colgantes,
14 enums consistentes, transacción BEGIN/COMMIT única, paréntesis balanceados).
**Pendiente:** ejecución real en servidor y revisión de la Coordinación de Informática (Gate 0).

**Siguientes pasos (Fase 0 → 1):**
1. Resolver [ABIERTO-01] a [ABIERTO-07] con DEOE / COTAPREP / Coordinación de Informática.
2. Ejecutar el DDL en QA y ajustar según revisión técnica (entrega formal del DB-03).
3. Cargar catálogos oficiales (distritos 1–24, municipios 1–113 completos, secciones, casillas,
   actas_esperadas, opciones_voto) desde fuentes IEM/INE — **nunca** desde los CSV de prueba.
4. Diseñar el ETL de publicación (agregados, cortes, ZIP/CSV 18.5, LEEME, hashes) y las
   pruebas de conciliación CP-01…CP-12 contra los CSV de `PREP/`.
5. Congelar el modelo (v1.0) al cerrar el Gate 0 (15-ene-2027).
