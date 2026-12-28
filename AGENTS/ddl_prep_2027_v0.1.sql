-- ============================================================================
-- DDL inicial — Base de datos del sistema web PREP Michoacán 2027
-- Versión: v0.1 — BORRADOR PARA VALIDACIÓN (no congelar; ver decisiones abiertas)
-- Fecha: 28-dic-2026 | Fase 0 del Plan de desarrollo (Gate 0: 15-ene-2027)
-- Destino: PostgreSQL 16+
--
-- Fuentes normativas/técnicas:
--   * PTO: 261203 Proyecto Proceso Tecnico Operativo_03_12_2026.docx
--   * Modelo de datos de salida: LEEME.txt + CSV de PREP/20270606_2200_*.zip
--   * Auditoría prototipo v3.0: PREP/261212_Informe_PREP_2027_Auditoria_Estructural_Relacional_Integrada.docx (H-01..H-10, DB-01..DB-06)
--   * Plan: Plan_desarrollo_sistema_web_PREP.md (§3.2, §4)
--
-- Convenciones:
--   * [ABIERTO-xx] = decisión pendiente de validación institucional (ver DER_BaseDatos_PREP_v0.1.md).
--   * Esquemas: cat (catálogos) · seg (seguridad/auditoría) · oltp (captura/operación) · pub (publicación inmutable).
--   * Tablas de solo agregación (auditoría, trazabilidad, publicación) son INMUTABLES por trigger.
-- ============================================================================

BEGIN;

-- ----------------------------------------------------------------------------
-- 0. Esquemas
-- ----------------------------------------------------------------------------
CREATE SCHEMA IF NOT EXISTS cat;   -- catálogos electorales y territoriales
CREATE SCHEMA IF NOT EXISTS seg;   -- usuarios, roles, sesiones, auditoría de sistema
CREATE SCHEMA IF NOT EXISTS oltp;  -- núcleo transaccional: actas, capturas, validaciones, trazabilidad
CREATE SCHEMA IF NOT EXISTS pub;   -- publicación: cortes, agregados, snapshots inmutables, archivos 18.5

-- ----------------------------------------------------------------------------
-- 1. Tipos enumerados
-- ----------------------------------------------------------------------------
CREATE TYPE cat.tipo_casilla AS ENUM ('B','C','E','S','M');
-- B=Básica · C=Contigua · E=Extraordinaria · S=Especial · M=Mesa de escrutinio (mesa sin sección) [DB-04]

CREATE TYPE cat.tipo_acta AS ENUM ('MR','RP');
-- MR=Mayoría relativa · RP=Representación proporcional (solo casillas especiales en Diputaciones; PTO/LEEME)

CREATE TYPE cat.modalidad AS ENUM ('ordinaria','anticipado','extranjero','preventiva');
-- Valores según LEEME.txt; la lista oficial debe confirmarse con el RE/PTO [ABIERTO-04]

CREATE TYPE cat.ubicacion AS ENUM ('urbana','no_urabana');
-- UBICACION_CASILLA del CSV; NULL en mesas sin sección

CREATE TYPE cat.tipo_opinion AS ENUM ('partido','coalicion','comun','independiente');
-- TIPO del CSV de candidaturas

CREATE TYPE cat.nivel_territorio AS ENUM ('entidad','distrito','municipio','seccion','casilla');
-- Niveles de agregación del portal y de la base de datos

CREATE TYPE oltp.origen_acta AS ENUM ('CATD','Casilla','PREP_Casilla');
-- ORIGEN del CSV (CATD/Casilla) + origen por PREP Casilla (app móvil CAEL) según PTO

CREATE TYPE oltp.estado_acta AS ENUM (
    'esperada','acopiada','digitalizada',
    'capturada_1','capturada_2','capturada_3',
    'verificada','en_validacion',
    'contabilizada','no_contabilizada','fuera_catalogo','inconsistencia',
    'publicada','empaquetada','archivada'
);
-- Máquina de estados del plan §4.4. El mapeo a los valores oficiales de exportación
-- (recibida/capturada/pendiente…) vive en cat.mapeo_estados_exportacion [ABIERTO-04]

CREATE TYPE oltp.motivo_no_contabilizacion AS ENUM (
    'excede_lista_nominal','todos_ilegibles_sin_dato','otro'
);
-- Definiciones PTO: "Excede lista nominal" y "Todos ilegibles y/o sin dato" (se capturan y publican, no contabilizan)

CREATE TYPE oltp.cotejo AS ENUM ('SI','NO');
-- COTEJADA del CSV: SÍ/NO o vacío si no está informado (NULL)

CREATE TYPE oltp.resultado_comparacion AS ENUM ('iguales','diferentes');

CREATE TYPE oltp.tipo_incidencia AS ENUM (
    'paquete_no_entregado','casilla_no_instalada','paquete_sin_bolsa_o_sobre',
    'divergencia_letra_numero','cantidad_solo_letra','cantidad_solo_numero',
    'imagen_danada','otra'
);
-- Incidencias listadas en el plan §2.2

CREATE TYPE oltp.evento_traza AS ENUM (
    'recepcion_catd','movimiento_catd','digitalizacion','acopio',
    'captura_1','captura_2','captura_3',
    'verificacion_automatica','validacion','autorizacion_coordinador',
    'publicacion','empaquetado','archivo'
);
-- Cadena de custodia por acta (plan §7); sustituye bitácoras separadas
-- (bitacora_acopio, movimientos_catd, empaquetado = vistas/filtros de esta tabla)

CREATE TYPE pub.estado_corte AS ENUM ('generando','publicado','cerrado');

-- ----------------------------------------------------------------------------
-- 2. Catálogos (cat)
-- ----------------------------------------------------------------------------

CREATE TABLE cat.entidades (
    id           SMALLINT PRIMARY KEY CHECK (id > 0),          -- ID_ENTIDAD del CSV (16 = Michoacán)
    clave        VARCHAR(2)  NOT NULL UNIQUE,
    nombre       VARCHAR(120) NOT NULL,
    abreviatura  VARCHAR(10) NOT NULL                          -- Formato 18.10 (idEstado, abreviatura)
);

CREATE TABLE cat.municipios (
    id           SERIAL PRIMARY KEY,
    entidad_id   SMALLINT NOT NULL REFERENCES cat.entidades(id),
    numero       SMALLINT NOT NULL CHECK (numero BETWEEN 1 AND 999),  -- ID_MUNICIPIO oficial (1..113 en Michoacán)
    clave        VARCHAR(5),
    nombre       VARCHAR(120) NOT NULL,
    UNIQUE (entidad_id, numero),
    UNIQUE (entidad_id, id)
);
-- [ABIERTO-01] Cobertura CHERÁN (ID 24): el catálogo oficial debe cargarse COMPLETO y
-- validarse con cat.v_cobertura_territorial antes de cualquier publicación (H-02/DB-01).

CREATE TABLE cat.distritos_locales (
    id                    SERIAL PRIMARY KEY,
    entidad_id            SMALLINT NOT NULL REFERENCES cat.entidades(id),
    numero                SMALLINT NOT NULL CHECK (numero > 0),        -- ID_DISTRITO_LOCAL (1..24 en Michoacán)
    nombre                VARCHAR(120) NOT NULL,
    cabecera_municipio_id INTEGER,                                     -- FK agregada abajo (evita ciclo de creación)
    UNIQUE (entidad_id, numero)
);

CREATE TABLE cat.secciones (
    id           SERIAL PRIMARY KEY,
    entidad_id   SMALLINT NOT NULL REFERENCES cat.entidades(id),
    distrito_id  INTEGER REFERENCES cat.distritos_locales(id),
    municipio_id INTEGER REFERENCES cat.municipios(id),
    numero       SMALLINT NOT NULL CHECK (numero > 0),
    UNIQUE (entidad_id, numero)
);

ALTER TABLE cat.distritos_locales
    ADD CONSTRAINT fk_distrito_cabecera
    FOREIGN KEY (cabecera_municipio_id) REFERENCES cat.municipios(id);

CREATE TABLE cat.modalidades (
    clave              cat.modalidad PRIMARY KEY,
    nombre             VARCHAR(60) NOT NULL,
    requiere_seccion   BOOLEAN NOT NULL DEFAULT TRUE,
    requiere_ubicacion BOOLEAN NOT NULL DEFAULT TRUE,
    descripcion        TEXT
);
-- [ABIERTO-04/DB-04] Tabla de referencia de modalidades (integridad explícita para
-- mesas de voto anticipado/extranjero/preventiva sin sección ni ubicación urbana-no urbana).

CREATE TABLE cat.tipos_casilla (
    clave   cat.tipo_casilla PRIMARY KEY,
    nombre  VARCHAR(80) NOT NULL
);

CREATE TABLE cat.tipos_acta (
    clave   cat.tipo_acta PRIMARY KEY,
    nombre  VARCHAR(80) NOT NULL
);

CREATE TABLE cat.elecciones (
    id              SERIAL PRIMARY KEY,
    clave           VARCHAR(20)  NOT NULL UNIQUE,        -- GUB | DIP_LOC | AYUN
    nombre          VARCHAR(120) NOT NULL,
    cargo           VARCHAR(80)  NOT NULL,
    incluye_RP      BOOLEAN      NOT NULL DEFAULT FALSE, -- solo Diputaciones locales
    fecha_jornada   DATE,
    activa          BOOLEAN      NOT NULL DEFAULT TRUE
);

CREATE TABLE cat.casillas (
    id            SERIAL PRIMARY KEY,
    clave_casilla VARCHAR(20) NOT NULL UNIQUE,           -- CLAVE_CASILLA (p. ej. 160001B0100)
    entidad_id    SMALLINT NOT NULL REFERENCES cat.entidades(id),
    distrito_id   INTEGER REFERENCES cat.distritos_locales(id),
    municipio_id  INTEGER REFERENCES cat.municipios(id),
    seccion_id    INTEGER REFERENCES cat.secciones(id),  -- NULL en mesas sin sección [DB-04]
    id_casilla    SMALLINT NOT NULL CHECK (id_casilla > 0),
    tipo_casilla  cat.tipo_casilla NOT NULL,
    ext_contigua  SMALLINT CHECK (ext_contigua IS NULL OR ext_contigua > 0),
    ubicacion     cat.ubicacion,                         -- NULL en mesas sin sección
    lista_nominal INTEGER NOT NULL CHECK (lista_nominal >= 0),
    modalidad     cat.modalidad NOT NULL DEFAULT 'ordinaria',  -- [ABIERTO-07] ver decisión de diseño D-02
    estatus       VARCHAR(20) NOT NULL DEFAULT 'activa',
    CONSTRAINT ck_mesa_sin_seccion   CHECK (tipo_casilla <> 'M' OR seccion_id IS NULL),
    CONSTRAINT ck_mesa_sin_ubicacion CHECK (tipo_casilla <> 'M' OR ubicacion IS NULL),
    CONSTRAINT ck_contigua_con_ext   CHECK (tipo_casilla <> 'C' OR ext_contigua IS NOT NULL)
);
-- Nota: el catálogo territorial de casillas es el mismo para GUB/DIP_LOC/AYUN
-- (los tres CSV de casillas del paquete de prueba son idénticos). Las casillas NO
-- dependen de la elección; la elección entra por actas_esperadas (D-01).

CREATE TABLE cat.partidos (
    id           SERIAL PRIMARY KEY,
    clave        VARCHAR(10) NOT NULL UNIQUE,            -- PAN, PRI, PT, PVEM, PMC, MORENA, PRDM, PAZ, SOMOS
    nombre       VARCHAR(160) NOT NULL,
    abreviatura  VARCHAR(20)
);

CREATE TABLE cat.opciones_voto (
    id               SERIAL PRIMARY KEY,
    election_id      INTEGER NOT NULL REFERENCES cat.elecciones(id),
    id_candidatura   INTEGER NOT NULL,                   -- ID_CANDIDATURA del CSV de candidaturas
    tipo             cat.tipo_opinion NOT NULL,
    nivel            cat.nivel_territorio NOT NULL,      -- entidad (GUB) | distrito (DIP_LOC) | municipio (AYUN)
    id_distrito      INTEGER REFERENCES cat.distritos_locales(id),
    id_municipio     INTEGER REFERENCES cat.municipios(id),
    nombre           VARCHAR(200) NOT NULL,
    CONSTRAINT ck_nivel_opinion CHECK (
        (nivel = 'entidad'   AND id_distrito IS NULL AND id_municipio IS NULL) OR
        (nivel = 'distrito'  AND id_distrito IS NOT NULL AND id_municipio IS NULL) OR
        (nivel = 'municipio' AND id_distrito IS NULL AND id_municipio IS NOT NULL)
    ),
    UNIQUE NULLS NOT DISTINCT (election_id, id_candidatura, id_distrito, id_municipio)
);
-- Opción de voto por elección y territorio. NO_REGISTRADAS y NULOS no son opciones:
-- son columnas fijas del acta (como en el CSV 18.5) y se almacenan en capturas.datos.

CREATE TABLE cat.opcion_partidos (
    opcion_id   INTEGER NOT NULL REFERENCES cat.opciones_voto(id) ON DELETE CASCADE,
    partido_id  INTEGER NOT NULL REFERENCES cat.partidos(id),
    orden       SMALLINT NOT NULL DEFAULT 1,
    PRIMARY KEY (opcion_id, partido_id)
);
-- Composición N:M opción↔partido (coaliciones y candidaturas comunes; auditoría §10.5)

CREATE TABLE cat.actas_esperadas (
    id            SERIAL PRIMARY KEY,
    election_id   INTEGER NOT NULL REFERENCES cat.elecciones(id),
    casilla_id    INTEGER NOT NULL REFERENCES cat.casillas(id),
    tipo_acta     cat.tipo_acta NOT NULL,                -- MR o RP (en Diputaciones, una fila por tipo)
    UNIQUE NULLS NOT DISTINCT (election_id, casilla_id, tipo_acta)
);
-- Catálogo de actas esperadas = universo de ACTAS_ESPERADAS del resumen 18.5
-- (en Diputaciones incluye MR y RP, según LEEME).

CREATE TABLE cat.mapeo_estados_exportacion (
    estado_interno        oltp.estado_acta PRIMARY KEY,
    valor_csv             VARCHAR(30) NOT NULL,          -- [ABIERTO-04] confirmar con Formato 18.5 oficial
    visible_publicamente  BOOLEAN NOT NULL DEFAULT TRUE
);
-- Mapeo estado interno → valor de ESTADO_ACTA en la exportación.
-- Valores conocidos por LEEME: 'recibida' (ACTAS_REGISTRADAS), 'capturada' (ACTAS_CAPTURADAS),
-- 'pendiente' (estado interno con cifras en cero). El resto es provisional.

-- ----------------------------------------------------------------------------
-- 3. Seguridad y auditoría de sistema (seg)
-- ----------------------------------------------------------------------------

CREATE TABLE seg.usuarios (
    id               BIGSERIAL PRIMARY KEY,
    username         VARCHAR(60)  NOT NULL UNIQUE,
    nombre_completo  VARCHAR(200) NOT NULL,
    email            VARCHAR(200),
    mfa_habilitado   BOOLEAN NOT NULL DEFAULT FALSE,     -- obligatorio para roles críticos (plan §7)
    activo           BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE seg.roles (
    id      SERIAL PRIMARY KEY,
    clave   VARCHAR(40) NOT NULL UNIQUE,
    nombre  VARCHAR(120) NOT NULL
);

CREATE TABLE seg.permisos (
    id           SERIAL PRIMARY KEY,
    clave        VARCHAR(80) NOT NULL UNIQUE,
    descripcion  TEXT
);

CREATE TABLE seg.rol_permiso (
    rol_id        INTEGER NOT NULL REFERENCES seg.roles(id) ON DELETE CASCADE,
    permiso_id    INTEGER NOT NULL REFERENCES seg.permisos(id) ON DELETE CASCADE,
    PRIMARY KEY (rol_id, permiso_id)
);

CREATE TABLE seg.usuario_rol (
    usuario_id   BIGINT  NOT NULL REFERENCES seg.usuarios(id) ON DELETE CASCADE,
    rol_id       INTEGER NOT NULL REFERENCES seg.roles(id)   ON DELETE CASCADE,
    PRIMARY KEY (usuario_id, rol_id)
);
-- Separación de funciones (plan §7): quien captura no valida; quien valida no publica
-- sin autorización de coordinación. Se aplica por rol y se refuerza en la capa de aplicación.

CREATE TABLE seg.sesiones (
    id            BIGSERIAL PRIMARY KEY,
    usuario_id    BIGINT NOT NULL REFERENCES seg.usuarios(id),
    jti           VARCHAR(64) NOT NULL UNIQUE,
    ip            INET,
    user_agent    TEXT,
    creada_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
    expira_en     TIMESTAMPTZ NOT NULL,
    revocada_en   TIMESTAMPTZ
);

CREATE TABLE seg.auditoria (
    id             BIGSERIAL PRIMARY KEY,
    usuario_id     BIGINT REFERENCES seg.usuarios(id),
    accion         VARCHAR(40) NOT NULL,                 -- login, logout, cambio_estado, exportacion, etc.
    esquema_tabla  VARCHAR(60),
    registro_id    BIGINT,
    datos_antes    JSONB,
    datos_despues  JSONB,
    ip             INET,
    fecha_hora     TIMESTAMPTZ NOT NULL DEFAULT now()
);
-- INMUTABLE (trigger abajo). Distinguida de oltp.eventos_trazabilidad:
-- esta audita el sistema; la otra certifica la cadena de custodia electoral.

CREATE INDEX idx_auditoria_usuario_fecha ON seg.auditoria (usuario_id, fecha_hora);
CREATE INDEX idx_auditoria_registro      ON seg.auditoria (esquema_tabla, registro_id);
CREATE INDEX idx_sesiones_usuario        ON seg.sesiones (usuario_id);
CREATE INDEX idx_sesiones_expira         ON seg.sesiones (expira_en);

-- ----------------------------------------------------------------------------
-- 4. Núcleo transaccional (oltp)
-- ----------------------------------------------------------------------------

CREATE TABLE oltp.actas (
    id                          BIGSERIAL PRIMARY KEY,
    election_id                 INTEGER NOT NULL REFERENCES cat.elecciones(id),
    acta_esperada_id            INTEGER REFERENCES cat.actas_esperadas(id),
    -- NULL => acta FUERA DE CATÁLOGO: se registra, se captura y se publica con
    -- tratamiento separado, y NO forma parte de actas esperadas (plan §2.2, CP-08).
    casilla_id                  INTEGER REFERENCES cat.casillas(id),
    -- NULL solo en actas fuera de catálogo cuya unidad no existe en el catálogo oficial.
    ubicacion_descriptiva       JSONB,                    -- datos de ubicación capturados manualmente (fuera de catálogo)
    tipo_acta                   cat.tipo_acta NOT NULL,
    clave_acta                  VARCHAR(40) NOT NULL UNIQUE,   -- CLAVE_ACTA: elección + tipo de acta + unidad (LEEME)
    estado                      oltp.estado_acta NOT NULL DEFAULT 'esperada',
    origen                      oltp.origen_acta,
    fecha_acopio                TIMESTAMPTZ,              -- fecha/hora 24h de recepción en CATD (PTO)
    observaciones               TEXT,                     -- p. ej. "Excede lista nominal", "Todos ilegibles y/o sin dato"
    contabilizada               BOOLEAN,                  -- NULL hasta validación; alimenta CONTABILIZADA del 18.5
    motivo_no_contabilizacion   oltp.motivo_no_contabilizacion,
    cotejada                    oltp.cotejo,             -- COTEJADA: SÍ/NO/NULL
    fecha_publicacion           TIMESTAMPTZ,
    created_at                  TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at                  TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT ck_motivo_requerido_si_no_contabilizada
        CHECK (contabilizada IS DISTINCT FROM FALSE OR motivo_no_contabilizacion IS NOT NULL),
    CONSTRAINT ck_fuera_catalogo_coherente
        CHECK (acta_esperada_id IS NOT NULL OR estado IN ('fuera_catalogo','esperada'))
);

CREATE INDEX idx_actas_eleccion_estado ON oltp.actas (election_id, estado);
CREATE INDEX idx_actas_casilla         ON oltp.actas (casilla_id);
CREATE INDEX idx_actas_esperada        ON oltp.actas (acta_esperada_id);

CREATE TABLE oltp.actas_imagenes (
    id                    BIGSERIAL PRIMARY KEY,
    acta_id               BIGINT NOT NULL REFERENCES oltp.actas(id),
    objeto_ruta           VARCHAR(500) NOT NULL,          -- ruta S3/MinIO o almacenamiento institucional
    hash_sha256           CHAR(64) NOT NULL CHECK (hash_sha256 ~ '^[0-9a-f]{64}$'),
    -- [DB-05] hash SHA-256 POR IMAGEN REAL (en el prototipo todas las imágenes de una
    -- elección compartían un único hash; en producción cada acta debe tener el suyo)
    mime                  VARCHAR(50) NOT NULL DEFAULT 'image/png',
    tamano_bytes          BIGINT NOT NULL CHECK (tamano_bytes > 0),
    ancho_px              INTEGER,
    alto_px               INTEGER,
    calidad               SMALLINT CHECK (calidad BETWEEN 1 AND 5),
    version               INTEGER NOT NULL DEFAULT 1,
    es_principal          BOOLEAN NOT NULL DEFAULT FALSE,
    origen                oltp.origen_acta NOT NULL DEFAULT 'CATD',
    fecha_digitalizacion  TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (acta_id, version)
);

CREATE INDEX idx_imagenes_acta ON oltp.actas_imagenes (acta_id);

CREATE TABLE oltp.capturas (
    id           BIGSERIAL PRIMARY KEY,
    acta_id      BIGINT NOT NULL REFERENCES oltp.actas(id),
    usuario_id   BIGINT NOT NULL REFERENCES seg.usuarios(id),
    intento      SMALLINT NOT NULL CHECK (intento BETWEEN 1 AND 3),
    ciega        BOOLEAN NOT NULL,                        -- intentos 2 y 3 siempre ciegas (PTO)
    datos        JSONB NOT NULL,                          -- votos normalizados: {"votos":{opcion_id:n,…},"letra":{…},"numero":{…}}
    observaciones TEXT,
    estado       VARCHAR(20) NOT NULL DEFAULT 'en_proceso'
                 CHECK (estado IN ('en_proceso','enviada','comparada','anulada')),
    fecha_hora   TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (acta_id, intento)
);

CREATE INDEX idx_capturas_acta ON oltp.capturas (acta_id);

CREATE TABLE oltp.comparaciones (
    id             BIGSERIAL PRIMARY KEY,
    acta_id        BIGINT NOT NULL REFERENCES oltp.actas(id),
    captura_a_id   BIGINT NOT NULL REFERENCES oltp.capturas(id),
    captura_b_id   BIGINT NOT NULL REFERENCES oltp.capturas(id),
    resultado      oltp.resultado_comparacion NOT NULL,
    detalles       JSONB,                                 -- campos que difieren (para trazabilidad y validación)
    fecha_hora     TIMESTAMPTZ NOT NULL DEFAULT now()
);
-- Regla PTO: 1ª y 2ª capturas → si coinciden, concluye; si no, 3ª captura (ciega);
-- 2ª vs 3ª → si coinciden, concluye; si no, pasa a Validación.

CREATE INDEX idx_comparaciones_acta ON oltp.comparaciones (acta_id);

CREATE TABLE oltp.validaciones (
    id                            BIGSERIAL PRIMARY KEY,
    acta_id                       BIGINT NOT NULL REFERENCES oltp.actas(id),
    validador_id                  BIGINT NOT NULL REFERENCES seg.usuarios(id),
    coordinador_autorizacion_id   BIGINT REFERENCES seg.usuarios(id),  -- autorización excepcional (plan §2.1)
    tipificacion                  VARCHAR(60) NOT NULL,   -- excede_lista_nominal, todos_ilegibles_sin_dato, divergencia_letra_numero, fuera_catalogo, otra
    decision                      VARCHAR(30) NOT NULL CHECK (decision IN ('contabilizada','no_contabilizada')),
    resolucion                    TEXT,
    fecha_hora                    TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_validaciones_acta ON oltp.validaciones (acta_id);

CREATE TABLE oltp.incidencias (
    id               BIGSERIAL PRIMARY KEY,
    acta_id          BIGINT REFERENCES oltp.actas(id),
    tipo             oltp.tipo_incidencia NOT NULL,
    descripcion      TEXT NOT NULL,
    evidencia_ruta   VARCHAR(500),
    estado           VARCHAR(20) NOT NULL DEFAULT 'abierta'
                     CHECK (estado IN ('abierta','en_proceso','resuelta')),
    reportado_por    BIGINT REFERENCES seg.usuarios(id),
    resuelta_por     BIGINT REFERENCES seg.usuarios(id),
    fecha_reporte    TIMESTAMPTZ NOT NULL DEFAULT now(),
    fecha_resolucion TIMESTAMPTZ
);

CREATE INDEX idx_incidencias_estado ON oltp.incidencias (estado);
CREATE INDEX idx_incidencias_acta   ON oltp.incidencias (acta_id);

CREATE TABLE oltp.eventos_trazabilidad (
    id           BIGSERIAL PRIMARY KEY,
    acta_id      BIGINT REFERENCES oltp.actas(id),
    imagen_id    BIGINT REFERENCES oltp.actas_imagenes(id),
    evento       oltp.evento_traza NOT NULL,
    actor_tipo   VARCHAR(20) NOT NULL CHECK (actor_tipo IN ('usuario','sistema')),
    actor_id     BIGINT,
    fecha_hora   TIMESTAMPTZ NOT NULL DEFAULT now(),
    detalle      JSONB NOT NULL DEFAULT '{}'::jsonb,
    hash_evento  CHAR(64) CHECK (hash_evento IS NULL OR hash_evento ~ '^[0-9a-f]{64}$')
    -- Encadenamiento opcional de hashes para custodia reforzada (DB-05/plan §7)
);
-- INMUTABLE (append-only). Sustituye bitácoras separadas:
--   bitacora_acopio   => evento IN ('recepcion_catd','acopio','digitalizacion')
--   movimientos_catd  => evento = 'movimiento_catd'
--   empaquetado       => evento IN ('empaquetado','archivo')

CREATE INDEX idx_traza_acta_fecha ON oltp.eventos_trazabilidad (acta_id, fecha_hora);
CREATE INDEX idx_traza_evento     ON oltp.eventos_trazabilidad (evento);

-- ----------------------------------------------------------------------------
-- 5. Publicación (pub) — capa de lectura pública e inmutable
-- ----------------------------------------------------------------------------

CREATE TABLE pub.cortes_publicacion (
    id            SERIAL PRIMARY KEY,
    election_id   INTEGER NOT NULL REFERENCES cat.elecciones(id),
    numero_corte  INTEGER NOT NULL CHECK (numero_corte > 0),
    etiqueta      VARCHAR(20) NOT NULL,                   -- p. ej. '20270606_2200' (nomenclatura oficial 18.5)
    fecha_hora    TIMESTAMPTZ NOT NULL,
    estado        pub.estado_corte NOT NULL DEFAULT 'generando',
    hash_paquete  CHAR(64) CHECK (hash_paquete IS NULL OR hash_paquete ~ '^[0-9a-f]{64}$'),
    UNIQUE (election_id, numero_corte),
    UNIQUE (election_id, etiqueta)
);
-- Al menos 3 actualizaciones por hora (PTO); la última actualización y el cierre
-- se sujetan al acuerdo del Consejo General (plan §2.2).

CREATE TABLE pub.resumenes_corte (
    corte_id                            INTEGER PRIMARY KEY REFERENCES pub.cortes_publicacion(id) ON DELETE CASCADE,
    actas_esperadas                     INTEGER NOT NULL CHECK (actas_esperadas >= 0),
    actas_registradas                   INTEGER NOT NULL CHECK (actas_registradas >= 0),
    actas_fuera_catalogo                INTEGER NOT NULL CHECK (actas_fuera_catalogo >= 0),
    actas_capturadas                    INTEGER NOT NULL CHECK (actas_capturadas >= 0),
    porcentaje_capturadas               NUMERIC(6,4) NOT NULL CHECK (porcentaje_capturadas BETWEEN 0 AND 100),
    actas_contabilizadas                INTEGER NOT NULL CHECK (actas_contabilizadas >= 0),
    porcentaje_contabilizadas           NUMERIC(6,4) NOT NULL CHECK (porcentaje_contabilizadas BETWEEN 0 AND 100),
    actas_no_contabilizadas             INTEGER NOT NULL CHECK (actas_no_contabilizadas >= 0),
    lista_nominal_actas_contabilizadas  BIGINT NOT NULL CHECK (lista_nominal_actas_contabilizadas >= 0),
    total_votos_mr                      BIGINT NOT NULL CHECK (total_votos_mr >= 0),
    total_votos_rp                      BIGINT NOT NULL DEFAULT 0 CHECK (total_votos_rp >= 0),
    total_votos_c_cs                    BIGINT NOT NULL CHECK (total_votos_c_cs >= 0),
    total_votos_s_cs                    BIGINT NOT NULL CHECK (total_votos_s_cs >= 0),
    porcentaje_participacion            NUMERIC(6,4) NOT NULL CHECK (porcentaje_participacion BETWEEN 0 AND 100)
);
-- [ABIERTO-02/DB-02] La ambigüedad del prototipo (S_CS = "excluye especiales" ≠ "solo MR")
-- se resuelve almacenizando MR y RP en columnas EXPLÍCITAS y derivando C_CS/S_CS para
-- compatibilidad con el Formato 18.5. Semántica final por elección/modalidad: ratificar.
-- [ABIERTO-03/H-06] Los porcentajes se guardan con 4 decimales; el criterio de
-- TRUNCAMIENTO (no redondeo) se aplica en el ETL de publicación y debe publicarse.

CREATE TABLE pub.actas_publicadas (
    id             BIGSERIAL PRIMARY KEY,
    corte_id       INTEGER NOT NULL REFERENCES pub.cortes_publicacion(id),
    acta_id        BIGINT NOT NULL REFERENCES oltp.actas(id),
    election_id    INTEGER NOT NULL REFERENCES cat.elecciones(id),
    datos_snapshot JSONB NOT NULL,                        -- fila del acta tal como se publicó (estructura 18.5)
    hash_snapshot  CHAR(64) NOT NULL CHECK (hash_snapshot ~ '^[0-9a-f]{64}$'),
    imagen_hash    CHAR(64) CHECK (imagen_hash IS NULL OR imagen_hash ~ '^[0-9a-f]{64}$'),
    UNIQUE (corte_id, acta_id)
);
-- INMUTABLE: publicado no se edita (PTO: "una vez realizado lo anterior no se podrá
-- modificar la información"; CP-10). Cualquier corrección posterior = nuevo corte.

CREATE INDEX idx_pub_actas_corte    ON pub.actas_publicadas (corte_id);
CREATE INDEX idx_pub_actas_acta     ON pub.actas_publicadas (acta_id);
CREATE INDEX idx_pub_actas_eleccion ON pub.actas_publicadas (election_id);

CREATE TABLE pub.resultados_agregados (
    id                     BIGSERIAL PRIMARY KEY,
    corte_id               INTEGER NOT NULL REFERENCES pub.cortes_publicacion(id),
    election_id            INTEGER NOT NULL REFERENCES cat.elecciones(id),
    nivel                  cat.nivel_territorio NOT NULL,
    id_distrito            INTEGER REFERENCES cat.distritos_locales(id),
    id_municipio           INTEGER REFERENCES cat.municipios(id),
    opcion_id              INTEGER REFERENCES cat.opciones_voto(id),
    -- NULL en filas de control (no_registradas, nulos, total) y en MR/RP de diputaciones
    votos                  BIGINT NOT NULL CHECK (votos >= 0),
    porcentaje             NUMERIC(7,4),                  -- [ABIERTO-03] truncado a 4 decimales en el ETL
    actas_contabilizadas   INTEGER NOT NULL DEFAULT 0,
    orden                  SMALLINT
);
-- MR vs MR+RP en Diputaciones (CP-04): no duplicar votos; el resumen general de
-- entidad sí muestra MR+RP (siguiendo el criterio Morelos del LEEME).

CREATE INDEX idx_resultados_corte  ON pub.resultados_agregados (corte_id, election_id, nivel, id_distrito, id_municipio);
CREATE INDEX idx_resultados_opcion ON pub.resultados_agregados (opcion_id);

CREATE TABLE pub.archivos_publicados (
    id                 BIGSERIAL PRIMARY KEY,
    corte_id           INTEGER NOT NULL REFERENCES pub.cortes_publicacion(id),
    election_id        INTEGER NOT NULL REFERENCES cat.elecciones(id),
    tipo               VARCHAR(40) NOT NULL,              -- csv_actas | csv_candidaturas | zip | leeme | catalogo_casillas
    nombre_oficial     VARCHAR(200) NOT NULL,             -- p. ej. 20270606_2200_PREP_GUB_MICH.zip
    ruta               VARCHAR(500) NOT NULL,
    hash_sha256        CHAR(64) NOT NULL CHECK (hash_sha256 ~ '^[0-9a-f]{64}$'),
    tamano_bytes       BIGINT NOT NULL CHECK (tamano_bytes > 0),
    fecha_publicacion  TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (corte_id, nombre_oficial)
);
-- INMUTABLE. Zip global y por elección, LEEME.txt y catálogo de candidaturas
-- conforme al Formato 18.5 (CP-11).

CREATE INDEX idx_archivos_corte ON pub.archivos_publicados (corte_id);

-- ----------------------------------------------------------------------------
-- 6. Funciones y triggers
-- ----------------------------------------------------------------------------

-- 6.1 updated_at automático
CREATE OR REPLACE FUNCTION oltp.f_set_updated_at() RETURNS trigger AS $$
BEGIN
    NEW.updated_at := now();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_actas_updated_at
    BEFORE UPDATE ON oltp.actas
    FOR EACH ROW EXECUTE FUNCTION oltp.f_set_updated_at();

-- 6.2 Inmutabilidad de tablas de auditoría/publicación/trazabilidad
CREATE OR REPLACE FUNCTION seg.f_bloquear_modificacion() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'Tabla inmutable (%): no admite % (política de solo agregación)', TG_TABLE_NAME, TG_OP;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_pub_actas_inmutable
    BEFORE UPDATE OR DELETE ON pub.actas_publicadas
    FOR EACH ROW EXECUTE FUNCTION seg.f_bloquear_modificacion();

CREATE TRIGGER trg_pub_archivos_inmutable
    BEFORE UPDATE OR DELETE ON pub.archivos_publicados
    FOR EACH ROW EXECUTE FUNCTION seg.f_bloquear_modificacion();

CREATE TRIGGER trg_auditoria_inmutable
    BEFORE UPDATE OR DELETE ON seg.auditoria
    FOR EACH ROW EXECUTE FUNCTION seg.f_bloquear_modificacion();

CREATE TRIGGER trg_traza_inmutable
    BEFORE UPDATE OR DELETE ON oltp.eventos_trazabilidad
    FOR EACH ROW EXECUTE FUNCTION seg.f_bloquear_modificacion();

-- 6.3 RP solo en casillas especiales (PTO/LEEME: "RP sólo en casillas especiales de Diputaciones")
CREATE OR REPLACE FUNCTION cat.f_ck_rp_solo_especiales() RETURNS trigger AS $$
DECLARE
    v_tipo cat.tipo_casilla;
BEGIN
    IF NEW.casilla_id IS NULL THEN
        RETURN NEW;  -- acta fuera de catálogo sin casilla: se valida en el flujo de validación
    END IF;
    SELECT c.tipo_casilla INTO v_tipo FROM cat.casillas c WHERE c.id = NEW.casilla_id;
    IF NEW.tipo_acta = 'RP' AND v_tipo IS DISTINCT FROM 'S' THEN
        RAISE EXCEPTION 'Tipo de acta RP solo procede en casillas especiales (casilla_id=%, tipo_casilla=%)',
            NEW.casilla_id, v_tipo;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_esperadas_rp_especial
    BEFORE INSERT OR UPDATE ON cat.actas_esperadas
    FOR EACH ROW EXECUTE FUNCTION cat.f_ck_rp_solo_especiales();

CREATE TRIGGER trg_actas_rp_especial
    BEFORE INSERT OR UPDATE OF tipo_acta, casilla_id ON oltp.actas
    FOR EACH ROW EXECUTE FUNCTION cat.f_ck_rp_solo_especiales();

-- 6.4 Reglas de captura redundante: ceguedad y capturistas distintos por intento
CREATE OR REPLACE FUNCTION oltp.f_ck_captura() RETURNS trigger AS $$
DECLARE
    v_prev_usuario BIGINT;
BEGIN
    IF NEW.intento >= 2 AND NEW.ciega IS NOT TRUE THEN
        RAISE EXCEPTION 'La captura % debe ser ciega (sin acceso a capturas previas)', NEW.intento;
    END IF;
    SELECT c.usuario_id INTO v_prev_usuario
      FROM oltp.capturas c
     WHERE c.acta_id = NEW.acta_id AND c.intento = NEW.intento - 1;
    IF v_prev_usuario IS NOT NULL AND v_prev_usuario = NEW.usuario_id THEN
        RAISE EXCEPTION 'El capturista del intento % no puede repetir el intento % (regla de ceguedad PTO)',
            NEW.intento, NEW.intento - 1;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_capturas_reglas
    BEFORE INSERT OR UPDATE ON oltp.capturas
    FOR EACH ROW EXECUTE FUNCTION oltp.f_ck_captura();

-- ----------------------------------------------------------------------------
-- 7. Vistas de control
-- ----------------------------------------------------------------------------

CREATE OR REPLACE VIEW cat.v_municipios_sin_casillas AS
SELECT m.id, m.entidad_id, m.numero AS id_municipio, m.nombre
FROM cat.municipios m
WHERE NOT EXISTS (SELECT 1 FROM cat.casillas c WHERE c.municipio_id = m.id);
-- [ABIERTO-01] Debe devolver conjunto vacío (o estar justificado institucionalmente)
-- antes de cada publicación: previene repetir el hallazgo CHERÁN (H-02/DB-01).

CREATE OR REPLACE VIEW cat.v_cobertura_territorial AS
SELECT
    m.entidad_id,
    m.numero                                            AS id_municipio,
    m.nombre,
    (SELECT count(*) FROM cat.casillas c
      WHERE c.municipio_id = m.id)                      AS casillas,
    (SELECT count(*) FROM cat.actas_esperadas ae
       JOIN cat.casillas c2 ON c2.id = ae.casilla_id
      WHERE c2.municipio_id = m.id)                     AS actas_esperadas
FROM cat.municipios m;

CREATE OR REPLACE VIEW oltp.v_actas_por_publicar AS
SELECT a.*
FROM oltp.actas a
WHERE a.estado IN ('contabilizada','no_contabilizada','fuera_catalogo')
  AND a.fecha_publicacion IS NULL;
-- Candidateas al siguiente corte (captura y verificación concluidas; PTO: publicación
-- automática una vez concluidas captura y verificación).

CREATE OR REPLACE VIEW cat.v_actas_fuera_catalogo_view AS
SELECT a.id, a.clave_acta, a.election_id, a.estado, a.ubicacion_descriptiva, a.created_at
FROM oltp.actas a
WHERE a.acta_esperada_id IS NULL;

-- ----------------------------------------------------------------------------
-- 8. Datos semilla (catálogos maestros; los territoriales se cargan por ETL en Fase 1)
-- ----------------------------------------------------------------------------

INSERT INTO cat.entidades (id, clave, nombre, abreviatura) VALUES
    (16, 'MIC', 'Michoacán', 'MIC')
ON CONFLICT DO NOTHING;

INSERT INTO cat.tipos_casilla (clave, nombre) VALUES
    ('B','Básica'), ('C','Contigua'), ('E','Extraordinaria'),
    ('S','Especial'), ('M','Mesa de escrutinio (sin sección)')
ON CONFLICT DO NOTHING;

INSERT INTO cat.tipos_acta (clave, nombre) VALUES
    ('MR','Mayoría relativa'), ('RP','Representación proporcional')
ON CONFLICT DO NOTHING;

-- [ABIERTO-04] requiere_seccion/requiere_ubicacion de modalidades especiales: confirmar
-- con catálogo oficial. Valores provisionales según LEEME/auditoría (mesas sin sección
-- ni ubicación urbana-no urbana en anticipado/extranjero/preventiva).
INSERT INTO cat.modalidades (clave, nombre, requiere_seccion, requiere_ubicacion, descripcion) VALUES
    ('ordinaria',  'Ordinaria',                  TRUE,  TRUE,  'Casilla ordinaria.'),
    ('anticipado', 'Voto anticipado',            FALSE, FALSE, 'Mesas sin sección/ubicación (confirmar).'),
    ('extranjero', 'Voto en el extranjero',      FALSE, FALSE, 'Mesas sin sección/ubicación (confirmar).'),
    ('preventiva', 'Voto prisión preventiva',    FALSE, FALSE, 'Mesas sin sección/ubicación (confirmar).')
ON CONFLICT DO NOTHING;

INSERT INTO cat.elecciones (clave, nombre, cargo, incluye_RP, fecha_jornada) VALUES
    ('GUB',     'Gubernatura 2027',           'Gobernatura del Estado',            FALSE, DATE '2027-06-06'),
    ('DIP_LOC', 'Diputaciones locales 2027',  'Diputaciones locales (MR y RP)',    TRUE,  DATE '2027-06-06'),
    ('AYUN',    'Ayuntamientos 2027',         'Presidencias municipales',          FALSE, DATE '2027-06-06')
ON CONFLICT DO NOTHING;

INSERT INTO cat.partidos (clave, nombre) VALUES
    ('PAN','Partido Acción Nacional'),
    ('PRI','Partido Revolucionario Institucional'),
    ('PT','Partido del Trabajo'),
    ('PVEM','Partido Verde Ecologista de México'),
    ('PMC','Partido del Centro Democrático'),
    ('MORENA','Movimiento Regeneración Nacional'),
    ('PRDM','Partido de la Revolución Democrática'),
    ('PAZ','Partido Unidad Nacional'),
    ('SOMOS','Sigamos Haciendo Historia')  -- verificar denominación oficial al cargar el catálogo
ON CONFLICT DO NOTHING;

INSERT INTO seg.roles (clave, nombre) VALUES
    ('admin_sistema',          'Administrador del sistema'),
    ('coordinacion_operacion', 'Coordinación de Operación PREP'),
    ('coordinacion_validacion','Coordinación de Validación'),
    ('capturista',             'Capturista'),
    ('verificador',            'Verificador'),
    ('validador',              'Validador'),
    ('devops_sre',             'DevOps / SRE'),
    ('seguridad_info',         'Seguridad de la información'),
    ('consulta_auditoria',     'Consulta / auditoría')
ON CONFLICT DO NOTHING;

-- [ABIERTO-04] PROVISIONAL: valores conhecidos por LEEME ('recibida', 'capturada',
-- 'pendiente'); el mapeo completo debe confirmarse contra el Formato 18.5 oficial.
INSERT INTO cat.mapeo_estados_exportacion (estado_interno, valor_csv, visible_publicamente) VALUES
    ('esperada',         'pendiente',  FALSE),
    ('acopiada',         'recibida',   TRUE),
    ('digitalizada',     'recibida',   TRUE),
    ('capturada_1',      'capturada',  TRUE),
    ('capturada_2',      'capturada',  TRUE),
    ('capturada_3',      'capturada',  TRUE),
    ('verificada',       'capturada',  TRUE),
    ('en_validacion',    'capturada',  TRUE),
    ('contabilizada',    'capturada',  TRUE),
    ('no_contabilizada', 'capturada',  TRUE),
    ('fuera_catalogo',   'capturada',  TRUE),
    ('inconsistencia',   'pendiente',  FALSE),
    ('publicada',        'capturada',  TRUE),
    ('empaquetada',      'capturada',  TRUE),
    ('archivada',        'capturada',  TRUE)
ON CONFLICT DO NOTHING;

COMMIT;

-- ============================================================================
-- Fin del DDL v0.1. Próximos pasos (Fase 1):
--   1) Cargar catálogos oficiales (entidad, distritos 1..24, municipios 1..113 COMPLETO,
--      secciones, casillas, actas_esperadas, opciones_voto y composición de partidos)
--      desde las fuentes oficiales del IEM/INE — NO desde los CSV de prueba.
--   2) Resolver [ABIERTO-01..07] con DEOE/COTAPREP/Coordinación de Informática.
--   3) Implementar ETL de publicación (agregados, cortes, ZIP/CSV 18.5, LEEME, hashes).
--   4) Pruebas de conciliación contra los CSV de PREP/ (CP-01..CP-12 del plan).
-- ============================================================================
