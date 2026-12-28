# Diagramas de procesos — Sistema web del PREP Michoacán 2026–2027

**Versión:** v0.1 · 28-dic-2026 · **Estado:** borrador para validación (Gate 0: 15-ene-2027)
**Propósito:** vista de **procesos** del sistema (complementa al DER, que es la vista de **datos**, y al Plan de desarrollo, que es la vista de **alcance**).
**Fuentes:** fases y procedimientos del PTO (`261203 Proyecto Proceso Tecnico Operativo_03_12_2026.docx`), módulos del plan (§2.1), máquina de estados del DER (§4.4) y hallazgos de la auditoría v3.0.

---

## Índice

1. [Proceso maestro end-to-end (fases del PTO)](#1-proceso-maestro-end-to-end)
2. [Captura redundante, verificación y contabilización (detalle)](#2-captura-redundante-verificación-y-contabilización)
3. [Pipeline de publicación y cortes](#3-pipeline-de-publicación-y-cortes)
4. [Secuencia por actores (jornada electoral)](#4-secuencia-por-actores)
5. [Operación de jornada y contingencia](#5-operación-de-jornada-y-contingencia)
6. [Trazabilidad: proceso → módulo → tablas → pruebas](#6-trazabilidad)

---

## 1. Proceso maestro end-to-end

Las seis fases del PTO, desde la casilla hasta el empaquetado. La toma fotográfica con PREP Casilla se **privilegia** cuando se cumplen sus condiciones; en caso contrario, la acta se digitaliza en el CATD con escáner.

```mermaid
flowchart TD
    subgraph P0["Fase 0 · Jornada electoral (6-jun-2027)"]
        A1["Cierre de votación en casilla"]
        A2["MDC llena el AEC<br/>(Programa de Asistencia Electoral)"]
        A3{"¿Se cumplen las condiciones<br/>para usar PREP Casilla?"}
        A4["CAEL fotografía el Acta PREP<br/>con la app PREP Casilla"]
        A5["Envío de imagen y metadatos al CRID<br/>(reintentos e idempotencia)"]
    end

    subgraph P1["Fase 1 · Acopio y digitalización — CATD (116 sedes)"]
        B1["Recepción del Acta PREP / Bolsa PREP"]
        B2{"¿Paquete completo?<br/>(bolsa / sobre)"}
        B3["Registro de incidencia<br/>(paquete no entregado, casilla no instalada,…)"]
        B4["Bitácora de Acopio<br/>fecha y hora, formato 24 h"]
        B5["Digitalización con escáner<br/>o recepción de imagen PREP Casilla"]
        B6["Identificador SHA-256 por imagen<br/>+ revisión de calidad en el CCV"]
    end

    subgraph P2["Fase 2 · Captura y verificación — CCV (2 sedes, Morelia)"]
        C1["Captura redundante<br/>intentos 1, 2 y 3 (ciegos)"]
        C2{"¿Capturas coinciden?"}
    end

    subgraph P3["Fase 3 · Validación de datos"]
        D1["Cotejo con el acta o su imagen<br/>(no autoriza alterar el contenido del acta)"]
        D2{"Decisión del validador"}
    end

    subgraph P4["Fase 4 · Publicación de resultados"]
        E1["Cortes automáticos:<br/>al menos 3 actualizaciones por hora"]
        E2["Portal público + API pública<br/>(leen exclusivamente la capa pub)"]
        E3["Base de datos descargable<br/>Formato 18.5 (ZIP/CSV + LEEME + hash)"]
        E4["Cierre de publicación<br/>acuerdo del Consejo General (art. 353 RE)"]
    end

    subgraph P5["Fase 5 · Empaquetado de actas — CATD"]
        F1["Archivo físico de las Actas PREP"]
        F2["Entrega a la presidencia del<br/>Consejo Electoral correspondiente"]
    end

    A1 --> A2 --> A3
    A3 -- "sí" --> A4 --> A5
    A3 -- "no" --> B1
    A5 --> B5
    B1 --> B2
    B2 -- "no" --> B3
    B2 -- "sí" --> B4
    B3 -. seguimiento .-> B4
    B4 --> B5 --> B6
    B6 --> C1 --> C2
    C2 -- "sí" --> E1
    C2 -- "no" --> D1 --> D2
    D2 -- "contabilizada" --> E1
    D2 -- "no contabilizada (con motivo)" --> E1
    B6 -. ruta física en paralelo .-> F1 --> F2
    E1 --> E2
    E1 --> E3
    E1 -.-> E4
```

> Las actas **fuera de catálogo** y las **incidencias** se detallan en el diagrama 2. El empaquetado físico (Fase 5) transcurre en paralelo al flujo de datos, en los CATD.

## 2. Captura redundante, verificación y contabilización

Procedimiento obligatorio del PTO para el núcleo operativo. Las reglas de ceguedad y de capturista distinto están reforzadas por trigger en la base de datos (`oltp.f_ck_captura`).

```mermaid
flowchart TD
    IN["Acta digitalizada disponible en el CCV<br/>(imagen con hash SHA-256)"] --> CHK{"¿La unidad está en el catálogo<br/>de actas esperadas?"}
    CHK -- "sí" --> ASG1["Asignación automática:<br/>capturista 1"]
    CHK -- "no" --> FUERA["Registro como acta FUERA DE CATÁLOGO<br/>estado = fuera_catalogo<br/>+ ubicación descriptiva"]
    FUERA --> PUBF["Publicación en corte<br/>con tratamiento separado<br/>(no forma parte de actas esperadas)"]

    ASG1 --> CAP1["Captura 1<br/>(con acceso a la imagen del acta)"]
    CAP1 --> ASG2["Asignación automática:<br/>capturista 2, persona distinta,<br/>captura CIEGA (trigger BD)"]
    ASG2 --> CAP2["Captura 2"]
    CAP2 --> CMP1{"Comparación automática<br/>captura 1 vs captura 2"}

    CMP1 -- "coinciden en su totalidad" --> VER["Acta VERIFICADA"]

    VER --> REGLA{"Reglas de contabilización (PTO):<br/>suma de votos ≤ lista nominal + representantes?<br/>¿existe al menos una cantidad legible?"}
    REGLA -- "sí cumple" --> CONT["CONTABILIZADA<br/>CONTABILIZADA=1, aporta a la votación publicada"]
    REGLA -- "excede lista nominal → Observaciones" --> NC["NO CONTABILIZADA<br/>se captura y publica igualmente;<br/>no suma a agregados"]
    REGLA -- "todos ilegibles y/o sin dato → Observaciones" --> NC

    CONT --> READY["Lista para publicación<br/>en el siguiente corte"]
    NC --> READY
    READY --> PUBAUTO["Publicación automática al concluir<br/>captura y verificación,<br/>dentro del horario autorizado"]

    CMP1 -- "discrepancia" --> ASG3["Asignación automática:<br/>capturista 3,<br/>sin acceso a capturas anteriores"]
    ASG3 --> CAP3["Captura 3 (ciega)"]
    CAP3 --> CMP2{"Comparación automática<br/>captura 2 vs captura 3"}
    CMP2 -- "coinciden en su totalidad" --> VER
    CMP2 -- "discrepancia persistente" --> VAL["Área de Validación:<br/>cotejo con el acta o su imagen<br/>(no autoriza alterar el contenido)"]
    VAL --> VDEC{"Resolución del validador<br/>+ autorización de coordinación"}
    VDEC -- "acta válida" --> CONT
    VDEC -- "no contabilizable (motivo tipificado)" --> NC
```

**Incidencias asociadas al acopio** (diagrama 1, nodo B3): paquete no entregado, casilla no instalada, paquete entregado sin bolsa/sobre, divergencia letra-número, cantidad solo en letra o solo en número → se registran en `oltp.incidencias` con seguimiento hasta su resolución.

## 3. Pipeline de publicación y cortes

Cada corte separa la escritura transaccional de la lectura pública (plan §3.2). Lo publicado es **inmutable**: cualquier corrección posterior implica un nuevo corte versionado (trigger de inmutabilidad en `pub`).

```mermaid
flowchart LR
    subgraph OLTP["Capa transaccional (oltp)"]
        T1["Actas verificadas / validadas<br/>pendientes de publicación"]
    end

    subgraph ETL["Proceso de publicación (colas Redis + Horizon)"]
        P1["Iniciar corte N<br/>etiqueta AAAAMMDDHHMM,<br/>número y fecha/hora"]
        P2["Extraer actas y aplicar reglas:<br/>CONTABILIZADA=1 suma a totales;<br/>MR y RP separados;<br/>fuera de catálogo con tratamiento aparte"]
        P3["Calcular agregados por nivel<br/>(entidad, distrito, municipio, sección, casilla)<br/>y participación sobre lista nominal<br/>de actas contabilizadas"]
        P4["Truncar porcentajes<br/>a 4 decimales (nunca redondear)"]
        P5["Generar CSV/ZIP Formato 18.5<br/>+ catálogo de candidaturas<br/>+ LEEME.txt (UTF-8, nomenclatura oficial)"]
        P6["Calcular hashes SHA-256<br/>de paquete, snapshots e imágenes"]
        P7["Guardar snapshot inmutable por acta<br/>(pub.actas_publicadas)<br/>y archivos (pub.archivos_publicados)"]
        P8["Marcar corte = publicado"]
    end

    subgraph DEST["Destinos de publicación"]
        D1["Portal público<br/>(caché / CDN)"]
        D2["API pública versionada<br/>(solo lectura)"]
        D3["Descargas oficiales<br/>(ZIP/CSV con hash verificable)"]
        D4["Difusores oficiales"]
    end

    T1 --> P1 --> P2 --> P3 --> P4 --> P5 --> P6 --> P7 --> P8
    P8 --> D1
    P8 --> D2
    P8 --> D3
    P8 --> D4
    P8 -.->|repetir: ≥ 3 cortes por hora| P1
    P8 -.->|cierre: acuerdo del Consejo General<br/>art. 353 RE| FIN["Cierre de publicación"]
```

## 4. Secuencia por actores

Visita cronológica de la jornada electoral, con la ruta alterna de digitalización física en CATD y el manejo de discrepancias.

```mermaid
sequenceDiagram
    autonumber
    actor CAEL as CAEL (en casilla)
    participant APP as App PREP Casilla
    participant CRID as CRID
    participant CATD as CATD (acopio)
    participant CCV as CCV (captura/verificación)
    participant VAL as Área de Validación
    participant COORD as Coordinación de Operación
    participant PUB as Sistema de publicación
    actor CIUD as Ciudadanía / partidos / prensa

    CAEL->>APP: Fotografía del Acta PREP (votación cerrada, AEC lleno)
    APP->>CRID: Imagen + metadatos (reintentos, idempotencia)
    Note over CATD: Ruta alterna: acopio físico,<br/>bitácora de 24 h y escáner
    CATD->>CCV: Imágenes digitalizadas (hash SHA-256 por imagen)
    CCV->>CCV: Captura 1 + Captura 2 ciega (otra persona)
    alt Capturas coinciden
        CCV->>CCV: Acta verificada + reglas de contabilización
    else Discrepancia entre capturas 1 y 2
        CCV->>CCV: Captura 3 ciega (sin acceso a previas)
        alt Capturas 2 y 3 coinciden
            CCV->>CCV: Acta verificada
        else Persiste la discrepancia
            CCV->>VAL: Remisión a validación
            VAL->>VAL: Cotejo con el acta o su imagen
            VAL->>COORD: Autorización excepcional (si aplica)
            VAL-->>CCV: Contabilizada / No contabilizada (motivo)
        end
    end
    CCV->>PUB: Datos verificados (publicación automática)
    loop Al menos 3 veces por hora
        PUB->>PUB: Corte: agregados + ZIP/CSV 18.5 + LEEME + hashes
    end
    PUB-->>CIUD: Portal público, API pública y descargas
    COORD->>PUB: Cierre de publicación (acuerdo del Consejo General)
```

## 5. Operación de jornada y contingencia

El portal debe seguir funcionando aunque falle un componente de escritura (plan §3.2); dos CCV previstos en Morelia (PTO).

```mermaid
flowchart TD
    J["Jornada electoral<br/>6-jun-2027"] --> MON["Centro de monitoreo 24/7<br/>métricas, logs, alertas, salud del sistema"]
    MON --> NORM["Operación normal:<br/>captura → verificación → cortes ≥ 3/hora"]
    NORM --> FAIL{"¿Fallo de componente?"}
    FAIL -- "no" --> NORM
    FAIL -- "fallo del CCV principal" --> CON1["Conmutación al segundo CCV<br/>(sedes en Morelia)"]
    FAIL -- "afectación en captura/escritura" --> DEG["Operación degradada:<br/>el portal y la API siguen leyendo<br/>de la capa pub (último corte publicado)"]
    FAIL -- "afectación en datos/infraestructura" --> DR["Plan de continuidad / DR:<br/>replica o recuperación documentada"]
    CON1 --> NORM
    DEG --> NORM
    DR --> NORM
    NORM --> CIERRE["Cierre de publicación +<br/>empaquetado + informe post-mortem"]
```

## 6. Trazabilidad

### 6.1 Proceso → módulo → tablas → responsables

| Proceso | Fase PTO | Módulo del sistema (plan §2.1) | Tablas principales (DER v0.1) | Responsables |
|---|---|---|---|---|
| Toma fotográfica en casilla | Fase complementaria | Integración PREP Casilla / CRID | `oltp.actas_imagenes` (origen `PREP_Casilla`), `oltp.eventos_trazabilidad` | CAEL |
| Recepción e incidencias | Acopio | Backoffice de operación | `oltp.actas`, `oltp.incidencias`, `oltp.eventos_trazabilidad` | Persona acopiadora (CATD) |
| Digitalización y calidad | Digitalización | Módulo de imágenes y actas | `oltp.actas_imagenes` (hash, calidad, versión) | CATD / CCV |
| Captura redundante | Captura | Captura y verificación redundante | `oltp.capturas`, `oltp.comparaciones` | Capturistas 1–3 |
| Contabilización | Captura/Verificación | Validación y contabilización | `oltp.actas` (`contabilizada`, `motivo_no_contabilizacion`) | Sistema / validador |
| Validación de discrepancias | Validación | Validación y contabilización | `oltp.validaciones` | Validador / Coordinación de Validación |
| Publicación y cortes | Publicación | Publicación y empaquetado | `pub.cortes_publicacion`, `pub.resumenes_corte`, `pub.resultados_agregados`, `pub.actas_publicadas`, `pub.archivos_publicados` | Coordinación de Operación / Informática |
| Cierre de publicación | Publicación | Publicación y empaquetado | `pub.cortes_publicacion.estado = cerrado` | Consejo General (decisión) / sistema |
| Empaquetado físico | Empaquetado | Backoffice de operación | `oltp.eventos_trazabilidad` (`empaquetado`, `archivo`) | CATD / presidencia del Consejo Electoral |
| Monitoreo y continuidad | (soporte) | Monitoreo y operación | logs/métricas externos + `seg.auditoria` | DevOps / SRE |

### 6.2 Diagramas → casos de prueba del plan (§6.2)

| Diagrama | Casos de prueba que valida |
|---|---|
| 1 (maestro) | CP-01 (actas por ubicación/modalidades), CP-08 (contabilización) |
| 2 (captura redundante) | CP-08, CP-09 (captura redundante: 1=2 concluye; discrepancia→3; 2=3 concluye; si no, validación) |
| 3 (publicación) | CP-04 (MR/RP), CP-06 (truncamiento 4 decimales), CP-07 (totales CSV vs pantalla), CP-10 (publicación inmutable), CP-11 (Formato 18.5) |
| 4 (secuencia) | CP-09, CP-12 (seguridad y continuidad) |
| 5 (contingencia) | CP-12 (respaldos, conmutación, operación degradada) |

### 6.3 Máquina de estados

La máquina de estados del acta (esperada → acopiada → … → archivada) está definida en `DER_BaseDatos_PREP_v0.1.md` §4.4; los diagramas de este documento muestran el **flujo de trabajo** que produce esas transiciones, cada una registrada en `oltp.eventos_trazabilidad`.

---

*Entregable de Fase 0 del Plan de desarrollo del sistema web PREP (COTAPREP 2026–2027, IEM). Los procedimientos corresponden al PTO vigente 03-dic-2026; cualquier cambio del PTO requiere actualizar estos diagramas (riesgo "Cambios normativos o del PTO" del plan §9).*
