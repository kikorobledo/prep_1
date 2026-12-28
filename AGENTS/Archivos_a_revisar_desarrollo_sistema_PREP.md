# Archivos a revisar a fondo para desarrollar el sistema web del PREP

Para desarrollar el sistema web del PREP, de todo el expediente solo una parte es especificación útil. Yo lo dividiría en **4 grupos prioritarios** y dejaría el resto como contexto administrativo.

## 1. Obligatorios: interfaz pública, formatos y datos de salida

Estos definen **cómo debe verse y qué debe publicar** el sitio:

| Archivo | Qué obtienes |
|---|---|
| `Manuales_plantillas_PREP26-27/Manuales/01. Manual_PREP_2027_OPL_formato_institucional_UTSI.pdf` | Manual funcional del sitio PREP 2027: pantallas, navegación, consultas por entidad/distrito/municipio/sección/casilla, base de datos, criterios de visualización. Es la referencia principal de UX. |
| `Manuales_plantillas_PREP26-27/Formato 18.5 del RE.pdf` | Especificación del **Formato 18.5**: nomenclatura y estructura de los archivos CSV/ZIP de resultados y catálogos. Crítico para el módulo de publicación y descargas. |
| `Manuales_plantillas_PREP26-27/Formato 18.10 del RE.pdf` | Catálogo de entidades y abreviaturas (idEstado, abreviatura). Útil para catálogos y validaciones. |
| `Manuales_plantillas_PREP26-27/Escenarios/01. OPL Gubernatura.pdf` | Ejemplo visual completo de la vista de Gubernatura (actas, participación, votos, estadística distrital). |
| `Manuales_plantillas_PREP26-27/Escenarios/02. OPL Diputaciones final.pdf` | Ejemplo visual de Diputaciones, incluyendo MR/RP. |
| `Manuales_plantillas_PREP26-27/Escenarios/03. Escenarios Seccion Casilla.pdf` | Flujo de consulta por sección y casilla, incluido el acta digitalizada. |
| `Manuales_plantillas_PREP26-27/Manuales/02. Instrumento de apoyo.pdf` | Especificaciones de diseño, componentes, Adobe XD, lineamientos visuales y de accesibilidad. |
| `Manuales_plantillas_PREP26-27/Manuales/03. Botones estados.pdf` | Estados de botones (activo, hover, pressed, focus, inactivo), colores y tipografía. |
| `Manuales_plantillas_PREP26-27/URL y contraseña Plantillas.pdf` | Enlaces y credenciales a las plantillas base del INE (web, móvil y versión oscura). Revísalo para acceder a los prototipos reales. |
| `Manuales_plantillas_PREP26-27/Assets/` | Recursos gráficos e iconografía por tipo de elección; no es lectura, es inventario de assets. |

## 2. Proceso operativo y alcance del sistema

Estos definen **cómo se reciben, capturan, verifican, transmiten y publican** los datos:

| Archivo | Qué obtienes |
|---|---|
| `261203 Proyecto Proceso Tecnico Operativo_03_12_2026.docx` | **PTO completo**: definiciones (Acta PREP, CATD, CCV, CAEL), fases, actores, digitalización, captura, verificación, transmisión, contingencias y publicación. Es el documento más importante para modelar flujos, roles y estados. |
| `261203 P.A. Proceso Técnico Operativo_03_12_2026.docx` | Proyecto de acuerdo que formaliza el PTO; úsalo para atribuciones y responsabilidades institucionales. |
| `261130 IEM-SE-CJC-422-2026 Acuerdo IEM-CG-80-2026.pdf` | Define el modelo de implementación **con tercero especializado**. Necesario para delimitar qué hace el IEM y qué el proveedor. |
| `Plan_Trabajo_Implementación_PREP.pdf` y `Plan_Trabajo_Implementación_PREP_18_11_2026.docx` | Plan de implementación: actividades, calendario, entregables, infraestructura (116 CATD, 2 CCV), pruebas, simulacros y seguridad. Útil para roadmap y arquitectura. |
| `Plan_Implementacion_PREP_24112026.pptx` y `Guion_Presentacion_Plan_Implementacion_PREP.docx` | Resumen ejecutivo del plan; sirve para entender rápido el alcance y las cifras del proyecto. |
| `261203_Informe_Noviembre_PREP_2026_Actualizado.docx` o `261203 Informe_Noviembre_2026.pdf` | Estado real del proyecto a noviembre: avances, acuerdos, riesgos, pendientes y siguientes hitos. |
| `Plan de Trabajo COTAPREP_11_11_26.pdf` | Versión aprobada del plan del Comité: funciones, sesiones, mecanismos de coordinación y seguimiento. Más de gobernanza que de software. |

## 3. Modelo de datos, prototipo y validaciones

Esta parte es clave si vas a construir el **backend de resultados, ETL y pruebas**:

| Archivo | Qué obtienes |
|---|---|
| `PREP/261212_Informe_PREP_2027_Auditoria_Estructural_Relacional_Integrada.docx` | Versión 3.0 del informe de auditoría del prototipo: hallazgos de integridad, tipos y relaciones de los CSV. Revísalo junto con el informe integrado v2.0. |
| `PREP/261212 Informe Integrado Revision Prototipo PREP 2027.docx/.pdf` | Revisión de vistas públicas (Inicio, Gubernatura, Diputaciones, Ayuntamientos, Base de Datos) contra los CSV. |
| `PREP/261211 Anexo Conciliacion CSV PREP 2027.docx` | Conciliación detallada de actas, campos, totales y reglas de negocio. Muy útil para definir validaciones. |
| Zips dentro de `PREP/`: `20270606_2200_PREP_GUB_MICH.zip`, `...DIP_LOC_MICH.zip`, `...AYUN_MICH.zip`, `...CATALOGO_MICH.zip` y `...PREP_MICH.zip` | **Datos simulados reales** del prototipo. Lee primero el `LEEME.txt` de cada ZIP y después los encabezados y filas de los CSV. Ahí está el modelo de datos de actas, candidaturas, catálogo de casillas, resumen y reglas (por ejemplo, filtrar `CONTABILIZADA=1`, separar MR/RP, mesas sin sección). |
| `PREP/Inicio.pdf` | Captura de la pantalla de inicio del prototipo en `informatica.iem.org.mx/prototipoPREP2027`. Sirve como referencia visual, no como especificación. |

## 4. Contexto legal y de gobernanza (lectura selectiva)

- `261105 Acuerdo COTAPREP.pdf` (Acuerdo IEM-CG-62/2026): atribuciones del COTAPREP y de la Comisión Temporal.
- `Guía maestra para la Coordinación del COTAPREP.pdf`: criterios de seguimiento y verificación.
- `RespuestaCONSULTA-YUC-2026-3ok.pdf`: escaneado de 22 páginas; probablemente interpretación del INE sobre contratación del tercero. Revísalo solo si te afecta el modelo de contratación.
- `261107 Dictamen_Tecnico_COTAPREP_IEM_06nov2026.docx` y cédulas de revisión: cambios y observaciones al Plan de Trabajo; útil para entender decisiones, no para programar.

## Lo que puedes omitir o revisar solo de pasada

- Versiones anteriores del Plan de Trabajo (`06_11_26`, `07_11_26`, `08_11_26`, `Plan de Trabajo COTAPREP.docx`).
- Oficios, acuses, convocatorias, correos Gmail y guiones de sesión: contexto administrativo.
- CVs, carta compromiso, constancia fiscal, `factura.jpeg`, `Cursos, idiomas y especialidades.png`.
- `261216 REFORMA ELECTORAL 16 12  2026.pdf`: periódico, no relacionado.
- `Rec_JCLM.pdf`: escaneo de una página sin texto útil para el sistema.
- `.~lock...`: archivo temporal.

## Orden recomendado de lectura

1. **Manual PREP 2027** + **Escenarios** + **Instrumento de apoyo** → entender la interfaz.
2. **Formato 18.5** + **Formato 18.10** → entender el contrato de datos de salida.
3. **PTO** + **Acuerdo IEM-CG-80/2026** → entender el proceso y responsabilidades.
4. **Informe de auditoría v3.0** + **Anexo de conciliación CSV** + **LEEME/CSV de los ZIP** → modelo de datos y validaciones.
5. **Plan de Implementación** + **Informe de noviembre** → alcance, calendario y estado.

Además, como esos archivos remiten al **Reglamento de Elecciones del INE, Anexo 13 (Lineamientos del PREP) y Anexo 18.5**, conviene conseguir la versión oficial vigente del INE para el desarrollo, porque el expediente contiene extractos y no sustituye la norma completa.
