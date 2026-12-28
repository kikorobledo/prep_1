# Glosario del proyecto — Sistema web del PREP Michoacán 2026–2027

**Proyecto:** Sistema web del Programa de Resultados Electorales Preliminares (PREP)
**Institución:** Instituto Electoral de Michoacán (IEM) — COTAPREP 2026–2027
**Versión:** v1.0 · 28-dic-2026
**Fuente principal de definiciones oficiales:** `261203 Proyecto Proceso Tecnico Operativo_03_12_2026.docx` (PTO), sección de definiciones; complementado con el Reglamento de Elecciones del INE (Anexo 13), el Manual PREP 2027 y el Plan de desarrollo del sistema web.

---

## 1. Instituciones y órganos

| Término | Definición |
|---|---|
| **IEM** | Instituto Electoral de Michoacán. Órgano responsable de la organización y ejecución del Proceso Electoral Ordinario Local 2026–2027, incluida la operación del PREP. |
| **INE** | Instituto Nacional Electoral. Autoriza y norma el PREP a través de su Reglamento de Elecciones (Anexo 13, Lineamientos del PREP). |
| **COTAPREP** | Comité Técnico Asesor del Programa de Resultados Electorales Preliminares. Instancia colegiada que asesora y da seguimiento a la implementación del PREP (Acuerdo IEM-CG-62/2026). |
| **Comisión del PREP** | Comisión Temporal para la Atención del Programa de Resultados Electorales Preliminares. |
| **Consejo General (CG)** | Órgano rector del IEM. Aprueba fechas y horas de inicio, última actualización y cierre de la publicación del PREP (Acuerdos IEM-CG-62/2026 e IEM-CG-80/2026). |
| **DEOE** | Dirección Ejecutiva de Organización Electoral. Área responsable de la organización electoral; junto con la Coordinación de Informática puede resolver casos no previstos en el PTO. |
| **Coordinación de Informática** | Área del IEM responsable del desarrollo, operación y seguridad del sistema informático del PREP. |
| **Coordinación de Operación** | Área responsable de coordinar y supervisar, a nivel central, la implementación y operación del PREP. |
| **UTSI** | Unidad Técnica de Servicios de Informática del INE. Emite manuales y plantillas oficiales del PREP (p. ej., oficio INE/UTSI/3904/2026). |
| **UTVOPL** | Unidad Técnica de Vinculación con los Organismos Públicos Locales del INE. Vincula al IEM con las especificaciones nacionales del proceso. |
| **Secretaría Técnica (del COTAPREP)** | Secretaría que integra expedientes, coteja entregables y somete observaciones (H-01…H-10, DB-01…DB-06) a consideración del Comité. |

## 2. Normativa y documentos rectores

| Término | Definición |
|---|---|
| **Reglamento de Elecciones (RE)** | Reglamento de Elecciones del INE. Marco normativo del PREP; su artículo 339 y 353 rigen fases y cierre de publicación. |
| **Lineamientos del PREP** | Lineamientos del Programa de Resultados Electorales Preliminares, correspondientes al **Anexo 13** del Reglamento de Elecciones del INE. |
| **PTO** | Proceso Técnico Operativo para la recepción, captura y transmisión de la información del PREP (versión vigente: 03-dic-2026). De observancia general y obligatoria; define fases, actores, procedimientos y contingencias. |
| **Formato 18.5** | Formato del RE que define la nomenclatura y estructura de los archivos CSV/ZIP de la base de datos de resultados del PREP (actas, candidaturas, resumen, LEEME). |
| **Formato 18.10** | Formato del RE con el catálogo de entidades federativas y sus abreviaturas (idEstado, abreviatura). |
| **Acuerdo IEM-CG-80/2026** | Acuerdo del Consejo General que determina que el diseño, implementación y operación del PREP se realizarán con apoyo de un tercero especializado, conservando el IEM la rectoría. |
| **Acuerdo IEM-CG-62/2026** | Acuerdo que crea el COTAPREP y define sus atribuciones. |
| **Manual PREP 2027** | Manual funcional oficial del sitio PREP 2027 (formato institucional UTSI): pantallas, navegación, consultas, criterios de visualización y plantillas. |
| **Instrumento de apoyo** | Documento de especificaciones de diseño del portal: componentes, Adobe XD, lineamientos visuales y de accesibilidad. |

## 3. Proceso electoral y modalidades de votación

| Término | Definición |
|---|---|
| **PEOL 2026–2027** | Proceso Electoral Ordinario Local 2026–2027 de Michoacán: gubernatura, diputaciones locales y ayuntamientos. Jornada electoral: 6 de junio de 2027. |
| **PEC 2026–2027** | Proceso Electoral 2026–2027 (denominación abreviada usada en oficios y plantillas). |
| **Jornada electoral** | Día de la votación (6-jun-2027); el sistema opera en modo de máxima disponibilidad y monitoreo 24/7. |
| **Gubernatura** | Elección para la gobernatura del Estado; resultado a nivel de entidad federativa (incluye voto extranjero). |
| **Diputaciones locales** | Elección de diputaciones locales, con dos tipos de acta: MR y RP. |
| **Ayuntamientos** | Elección de presidencias municipales; resultado a nivel de municipio. |
| **MR (Mayoría Relativa)** | Tipo de acta/fórmula de diputación por distrito. En el sistema: `TIPO_ACTA=MR`; sus votos no deben duplicarse con RP en tablas y gráficos MR. |
| **RP (Representación Proporcional)** | Tipo de acta/fórmula de diputación por principio de representación proporcional. **Solo procede en casillas especiales**; se publica en filas propias y el resumen general de entidad sí suma MR+RP. |
| **Voto ordinario** | Voto en casillas ordinarias de colectiva, con sección y ubicación urbana/no urbana. |
| **Voto anticipado** | Modalidad de votación anticipada; sus mesas pueden carecer de sección y ubicación urbana/no urbana. |
| **Voto de las y los michoacanos residentes en el extranjero** | Modalidad de votación extranjera; sus votos se incluyen en los acumulados de la gubernatura. |
| **Voto de personas en prisión preventiva** | Modalidad de votación preventiva; mesas sin ubicación urbana/no urbana. |
| **Modalidad** | Clasificación de la votación según el tipo de casilla/modalidad: ordinaria, anticipado, extranjero o preventiva (catálogo `cat.modalidades`). |

## 4. Elementos físicos e infraestructura

| Término | Definición |
|---|---|
| **Acta PREP** | Primera copia del Acta de Escrutinio y Cómputo destinada al PREP o, en su ausencia, cualquier copia del acta de escrutinio y cómputo. Es la unidad documental central del proceso. |
| **AEC** | Acta de Escrutinio y Cómputo para Mesa Directiva de Casilla, Voto Anticipado, Voto de Personas en Prisión Preventiva y Voto de Michoacanos Residentes en el Extranjero. |
| **Bolsa PREP** | Bolsa diseñada especialmente para cada proceso electoral, en la que se guarda el Acta PREP y se coloca por fuera del paquete electoral. |
| **Paquete electoral** | Conjunto de material electoral de una casilla, incluido el AEC; puede entregarse sin bolsa/sobre (supuesto de inconsistencia). |
| **Código QR** | Etiqueta de estampado bidimensional que almacena de forma codificada la información que permite identificar, por medios electrónicos, la casilla asociada al AEC; se adhiere al AEC original y a su primera copia. |
| **Identificador SHA** | Identificador único asociado al archivo de cada Acta PREP digitalizada; cadena de caracteres generada con el estándar criptográfico SHA-256 que representa de manera única cada imagen. En el sistema se almacena por imagen (`oltp.actas_imagenes.hash_sha256`). |
| **Casilla** | Unidad de recepción de votación. Tipos: **B**ásica, **C**ontigua, **E**straordinaria, **S**pecial y **M**esa (mesa de escrutinio, sin sección). |
| **Sección electoral** | División territorial de la votación; las mesas especiales pueden no tener sección. |
| **Distrito electoral local** | División para diputaciones locales; en Michoacán hay 24 distritos (ID 1–24). |
| **Municipio** | División territorial para ayuntamientos; en Michoacán el catálogo oficial abarca 113 municipios (ID 1–113; el prototipo omitía el ID 24 CHERÁN — hallazgo H-02/DB-01). |
| **Entidad federativa** | Michoacán (ID_ENTIDAD = 16). |
| **Lista nominal** | Total de ciudadanas y ciudadanos con derecho a votar en una casilla. La **lista nominal de actas contabilizadas** es la base del cálculo de la participación ciudadana. |
| **CATD** | Centro de Acopio y Transmisión de Datos. Instalados en las sedes de los 116 Consejos Electorales Distritales y Municipales; allí se realizan acopio, digitalización y empaquetado de actas. |
| **CCV** | Centro de Captura y Verificación. Se instalarán **dos sedes en Morelia**; allí se llevan a cabo captura, verificación y publicación. |
| **CRID** | Centro de Recepción de Imágenes y Transmisión de Datos. Recibe las imágenes enviadas desde PREP Casilla. |
| **PREP Casilla** | Aplicación móvil que permite al CAEL tomar fotografía del Acta PREP desde la MDC y enviarla al CRID para su captura. |
| **Escáner** | Equipo de digitalización de actas en los CATD, con revisión de calidad de imagen en los CCV. |
| **Sistema informático** | Conjunto de programas e infraestructura tecnológica para el acopio, digitalización, captura, verificación y publicación de datos e imágenes del PREP. Es el objeto de desarrollo de este proyecto. |

## 5. Fases del proceso PREP (según PTO)

| Término | Definición |
|---|---|
| **Toma fotográfica del Acta PREP en casilla** | Fase privilegiada: el CAEL fotografía el acta desde la MDC con PREP Casilla, siempre que la votación esté cerrada, el AEC este llenado, el CAEL esté en casillas a su cargo y tenga acceso al acta o bolsa. |
| **Acopio** | Fase de recepción de las Actas PREP en los CATD, anotando día y hora (formato 24 horas) en la Bitácora de Acopio. |
| **Digitalización** | Identificación de las actas acopiadas y captura digital de sus imágenes mediante escáner (o vía PREP Casilla); las imágenes se procesan en los CCV. |
| **Captura** | Registro, mediante el sistema informático, de los datos asentados en las Actas PREP; se realiza bajo procedimiento de **captura redundante**. |
| **Verificación** | Corroboración de que los datos capturados coinciden con los asentados en las actas o sus imágenes, conforme al procedimiento de captura redundante. |
| **Validación de datos** | Actividad complementaria para atender discrepancias remitidas por las áreas de revisión y captura, mediante cotejo con el acta o su imagen y aplicación de criterios del PTO. **No autoriza alterar el contenido del acta.** |
| **Publicación de resultados** | Divulgación de datos, imágenes y bases de datos del PREP y, en su caso, de los difusores oficiales. Inicio y última actualización sujetos a fechas y horas aprobadas por el Consejo General del IEM. |
| **Empaquetado de actas** | Última fase en los CATD: archivo de las Actas PREP para su entrega a la persona titular de la presidencia del Consejo Electoral correspondiente. |
| **Bitácora de acopio** | Registro (fecha y hora) de las actas acopiadas y digitalizadas que permite el seguimiento oportuno en el CATD. En el sistema se materializa como eventos de `oltp.eventos_trazabilidad`. |
| **Corte (de publicación)** | Cada actualización de datos, imágenes y bases de datos. Deben generarse **al menos tres actualizaciones por hora**; cada corte lleva fecha/hora, versión y hash. |
| **Cierre de publicación** | Última actualización, conforme al acuerdo del Consejo General y al artículo 353 del RE; puede cerrar anticipadamente cuando se cumplan las condiciones del numeral 6 de dicho artículo. |

## 6. Captura, verificación y reglas de contabilización

| Término | Definición |
|---|---|
| **Captura redundante** | Procedimiento obligatorio: primera captura; segunda captura automática por otra persona **sin ver la primera**; si coinciden, concluye; si no, tercera captura **sin acceso a las anteriores**; si 2ª y 3ª coinciden, concluye; si no, pasa a Validación. |
| **Captura ciega** | Modalidad de los intentos 2 y 3: el capturista no puede visualizar capturas previas ni repetir al capturista del intento anterior (regla reforzada por trigger en la BD). |
| **Área de Verificación** | Área encargada de revisar imágenes y datos de identificación y corroborar la correspondencia entre datos capturados y asentados en las actas. |
| **Cotejo** | Comparación y verificación de correspondencia entre datos (campo COTEJADA del acta: SÍ/NO/vacío). |
| **Inconsistencia** | Supuesto no regular en el acta: paquete no entregado, casilla no instalada, paquete entregado sin bolsa/sobre, divergencia letra-número, cantidad solo en letra o solo en número. Se trata conforme al Anexo 13 del RE, numeral 31. |
| **Excede lista nominal** | Supuesto en que la suma de votos asentados excede la lista nominal de la casilla más el máximo de representantes de partidos/candidaturas (o el máximo de boletas en casillas especiales). El acta **no se contabiliza**, pero se captura y publica; se registra en Observaciones. |
| **Todos ilegibles y/o sin dato** | Supuesto en que todos los campos de votos son ilegibles en letra y número, o vacíos, sin ninguna cantidad legible. El acta **no se contabiliza**; se registra en Observaciones. |
| **Acta contabilizada** | Acta de casilla aprobada de la que se tiene su Acta PREP, cuya suma de votos no excede la lista nominal (más representantes) y no cae en los supuestos de illegibilidad total. Aporta a la votación publicada (`CONTABILIZADA=1`). |
| **Acta no contabilizada** | Acta capturada que no aporta a la votación publicada (excede lista nominal, todos ilegibles, u otra causa validada). Se publica, pero no suma a agregados. |
| **Acta fuera de catálogo** | Acta de una unidad no incluida en el catálogo de actas esperadas. Se registra y publica con **tratamiento separado**; no forma parte de las actas esperadas. |
| **Actas esperadas** | Universo de actas programadas por elección (en diputaciones incluye MR y RP). Indicador `ACTAS_ESPERADAS` del resumen 18.5. |
| **Discrepancia** | Diferencia entre capturas (o entre datos e imagen) que impide concluir la captura redundante y remite el acta a Validación. |

## 7. Publicación, datos y salidas

| Término | Definición |
|---|---|
| **Resultados Electorales Preliminares** | Divulgación rápida de los resultados de la votación a partir de las actas capturadas y verificadas, con carácter preliminar y no definitivo. |
| **Portal público de resultados** | Sitio web de consulta ciudadana: inicio, consultas por cargo y territorio, mapas, acta digitalizada, "Tu Sección", descargas, modo claro/oscuro y versión móvil. |
| **Base de datos descargable** | Paquete ZIP/CSV en **Formato 18.5**: actas, catálogo de candidaturas, catálogo territorial, `LEEME.txt`, con nomenclatura oficial, UTF-8 y hash verificable. |
| **LEEME.txt** | Archivo de instrucciones incluido en cada ZIP que describe la estructura de los CSV, columnas, reglas de agregación y advertencias (datos de prueba, catálogos provisionales). |
| **Difusores oficiales** | Medios/servicios autorizados para difundir los resultados del PREP; la publicación también les aplica. |
| **TOTAL_VOTOS_ASENTADO** | Campo del acta: suma de campos numéricos disponibles (los ilegibles aportan cero). Solo se publica en la base de datos descargable; no se usa para agregados del portal. |
| **TOTAL_VOTOS_CALCULADO** | Campo del acta: mismo total numérico del acta del prototipo; base de los agregados del portal. |
| **TOTAL_VOTOS_C_CS / TOTAL_VOTOS_S_CS** | Indicadores de resumen: C_CS = total de actas contabilizadas incluyendo especiales (MR+RP en diputaciones); S_CS = total excluyendo especiales. Su semántica exacta está pendiente de ratificación (decisión ABIERTO-02 / hallazgo DB-02). |
| **CONTABILIZADA** | Campo binario del acta (1 = aporta a la votación publicada; 0 = no aporta). Regla de oro para reproducir sumas: filtrar `CONTABILIZADA=1` antes de acumular. |
| **Agregados** | Cálculos de votos y porcentajes por opción política y territorio (entidad, distrito, municipio, sección, casilla) para cada corte. MR y RP se mantienen separados; el resumen general de entidad sí muestra MR+RP en diputaciones. |
| **Porcentaje de participación ciudadana** | Porcentaje calculado con base en la lista nominal de las actas contabilizadas; se expresa con **cuatro decimales truncados** (criterio pendiente de formalizar — ABIERTO-03/H-06). |
| **Publicación inmutable** | Principio del sistema: una vez publicada la información de un acta, **no puede modificarse**; cualquier corrección implica un nuevo corte versionado (trigger de inmutabilidad en la BD). |
| **Cadena de custodia** | Registro trazable del origen, recepción, transformación, publicación y empaquetado de cada acta (tabla `oltp.eventos_trazabilidad`, append-only). |
| **Hash SHA-256 / código de integridad** | Cadena de 64 caracteres hexadecimales que identifica de manera única la imagen o el paquete de un acta; permite verificar integridad en publicación y descarga. |

## 8. Personas y roles

| Término | Definición |
|---|---|
| **CAEL** | Capacitador(a) Asistente Electoral Local. Persona autorizada para tomar fotografía del acta en casilla con PREP Casilla. |
| **MDC** | Mesa Directiva de Casilla. |
| **FMDC** | Funcionaria(o) de Mesa Directiva de Casilla. |
| **SE (Supervisor(a) Electoral)** | Funcionaria(o) que supervisa casillas conforme al Programa de Asistencia Electoral. |
| **Programa de Asistencia Electoral** | Programa que integra las actividades de Supervisoras/es Electorales y CAES durante el proceso. |
| **Persona acopiadora** | Funcionaria que recibe las actas en el CATD y registra su bitácora de acopio. |
| **Capturista** | Persona que registra los datos del acta en el sistema (intentos 1, 2 o 3 de captura redundante). |
| **Verificador(a)** | Persona que corroborla la correspondencia entre datos capturados e imagen del acta. |
| **Validador(a)** | Persona del Área de Validación que resuelve discrepancias mediante cotejo con el acta. |
| **Coordinador(a) de Operación / de Validación** | Autoriza la publicación y la autorización excepcional en validaciones. |
| **Coordinador(a) del PREP** | Coordina la operación del PREP; notifica la finalización del arribo de paquetes esperados. |
| **Presidente(a) del Consejo Electoral** | Autoridad que recibe el empaquetado final de actas y puede facilitar actas pendientes de digitalización antes del cierre. |
| **Consejo Electoral Distrital / Municipal** | Consejos (116 sedes de CATD) que supervisan las actividades del PREP en su jurisdicción. |
| **Tercero especializado** | Proveedor externo que, conforme al Acuerdo IEM-CG-80/2026, auxilia al IEM en el diseño, implementación y operación del PREP, conservando el IEM la rectoría. |

## 9. Términos técnicos del sistema (desarrollo)

| Término | Definición |
|---|---|
| **Sistema web del PREP** | Aplicación en desarrollo: portal público + API + backoffice de operación, conforme al `Plan_desarrollo_sistema_web_PREP.md`. |
| **Stack institucional** | Laravel 13 + Livewire 4 + Tailwind 4 + Alpine.js, PHP 8.6+, PostgreSQL/MySQL, Redis, Nginx (según §3.1 del plan). |
| **OLTP** | Online Transaction Processing: base transaccional de captura/verificación/validación (esquema `oltp`). Separada de la lectura pública para aislar la jornada electoral. |
| **Capa de publicación (`pub`)** | Base de lectura pública: cortes, agregados, snapshots inmutables y archivos 18.5. El portal y la API pública leen exclusivamente de aquí. |
| **DER** | Diagrama Entidad-Relación. Entregable `DER_BaseDatos_PREP_v0.1.md` (33 tablas, 4 esquemas). |
| **DDL** | Data Definition Language: script de creación del esquema (`ddl_prep_2027_v0.1.sql`, PostgreSQL 16+). |
| **Esquemas de BD** | `cat` (catálogos), `seg` (seguridad/auditoría), `oltp` (captura/operación), `pub` (publicación inmutable). |
| **Snapshot inmutable** | Copia congelada de un acta publicada por corte (`pub.actas_publicadas`), con hash; bloqueada ante UPDATE/DELETE. |
| **Corte versionado** | Conjunto de datos e imágenes publicados en una fecha/hora, con número, etiqueta (p. ej. `20270606_2200`), estado y hash de paquete. |
| **API pública** | Interfaz de solo lectura versionada y con caché para el portal, difusores oficiales e integraciones autorizadas. |
| **MFA** | Multi-Factor Authentication: obligatorio para perfiles críticos (captura, validación, publicación, administración). |
| **ETL de publicación** | Proceso que calcula agregados, genera cortes, ZIP/CSV 18.5, LEEME y hashes desde la capa transaccional hacia `pub`. |
| **Gate (hito de control)** | Punto de aprobación del plan (Gate 0…Gate 7); el Gate 0 (15-ene-2027) aprueba alcance, arquitectura y modelo de datos. |
| **Simulacro** | Prueba operativa en ambiente equivalente a producción con datos de prueba y URLs autorizadas, previa a la jornada. |
| **Go/no-go** | Decisión formal (Gate 7, 4-jun-2027) de liberar el sistema a producción. |
| **Datos simulados / de prueba** | Datos del prototipo (corte 06/06/2027 22:00) usados en QA y simulacros; deben marcarse visiblemente y nunca tratarse como reales. |
| **WCAG 2.2 AA** | Estándar de accesibilidad web exigido al portal (navegación por teclado, lectores de pantalla, contraste). |
| **OWASP ASVS** | Estándar de verificación de seguridad de aplicaciones usado en las pruebas de seguridad. |

## 10. Siglas de documentos y oficios del expediente

| Sigla | Significado |
|---|---|
| **IEM-DEOE-xxx/2026** | Oficios de la Dirección Ejecutiva de Organización Electoral del IEM. |
| **IEM-COTAPREP-xxx/2026** | Oficios del COTAPREP. |
| **IEM-SE-CJC-422-2026** | Oficio de la Secretaría Ejecutiva relacionado con el Acuerdo IEM-CG-80/2026. |
| **INE/UTSI/xxxx/2026** | Oficios de la Unidad Técnica de Servicios de Informática del INE. |
| **IN/UTVOPL/xxxx/2026** | Oficios de la Unidad Técnica de Vinculación con los Organismos Públicos Locales del INE. |
| **H-01…H-10** | Hallazgos de la revisión del prototipo (informe integrado v2.0/v3.0). |
| **DB-01…DB-06** | Hallazgos de la auditoría estructural-relacional de los CSV (informe v3.0). |
| **CP-01…CP-12** | Casos de prueba obligatorios derivados de la auditoría (plan §6.2). |
| **ABIERTO-01…07** | Decisiones pendientes de validación institucional en el modelo de datos v0.1. |

---

*Glosario generado como entregable de Fase 0 del Plan de desarrollo del sistema web PREP. Las definiciones de las secciones 1–8 provienen textual o parasínteticamente del PTO 03-dic-2026 y del expediente COTAPREP; las de la sección 9 del plan de desarrollo y el DER v0.1.*
