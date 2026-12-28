# Plan de elaboración para el desarrollo del sistema web del PREP

**Proyecto:** Sistema web del Programa de Resultados Electorales Preliminares (PREP)  
**Institución:** Instituto Electoral de Michoacán (IEM) — COTAPREP 2026–2027  
**Proceso:** Proceso Electoral Ordinario Local 2026–2027  
**Fecha de elaboración:** 28 de diciembre de 2026  
**Jornada electoral:** 6 de junio de 2027  
**Referencias principales:** `261203 Proyecto Proceso Tecnico Operativo_03_12_2026.docx`, `Manual_PREP_2027_OPL_formato_institucional_UTSI.pdf`, `Formato 18.5 del RE.pdf`, `Formato 18.10 del RE.pdf`, `Plan_Trabajo_Implementación_PREP_18_11_2026.docx`, `261212_Informe_PREP_2027_Auditoria_Estructural_Relacional_Integrada.docx` y paquetes CSV de `PREP/`.

---

## 1. Objetivo

Construir e implementar un sistema web confiable, trazable, seguro y escalable que cubra:

1. La **recepción, registro, digitalización, captura redundante, verificación, validación, publicación y empaquetado** de las Actas PREP.
2. El **portal público de resultados** con la experiencia, plantillas, niveles de consulta, mapas, imágenes de actas y descargas exigidas por el INE.
3. La **generación y publicación de la base de datos** en formato Formato 18.5 (CSV/ZIP), con cortes versionados, hashes y reglas de agregación auditables.
4. La **operación interna** de CATD, CCV, DEOE, Coordinación de Informática, COTAPREP y perfiles de captura, verificación, validación y publicación.

El sistema debe ser consistente con el **Proceso Técnico Operativo (PTO)** vigente y con el **Anexo 13 del Reglamento de Elecciones del INE**, y debe cubrir los hallazgos y criterios de aceptación del informe de auditoría del prototipo (v3.0).

> **Nota de alcance institucional:** El Acuerdo IEM-CG-80/2026 determina que el diseño, implementación y operación del PREP se realizarán con el apoyo de un tercero especializado, conservando el IEM la responsabilidad y rectoría. Este plan sirve tanto si el desarrollo lo ejecuta el tercero como si el IEM lo usa como base de supervisión, especificación y aseguramiento de calidad. Antes de iniciar debe definirse formalmente el alcance entre IEM, tercero y áreas internas.

---

## 2. Alcance funcional

### 2.1 Módulos del sistema

| Módulo | Usuarios | Funciones principales |
|---|---|---|
| **Portal público de resultados** | Ciudadanía, partidos, candidaturas, prensa | Inicio, guía de navegación, consulta por cargo, filtros territoriales, resultados por candidatura/partido, mapas, estadística distrital/municipal, participación ciudadana, Tu Sección, acta digitalizada, share URL, ayuda, modo claro/oscuro, versión móvil, descarga de base de datos. |
| **API pública de consulta** | Portal, difusores oficiales, integraciones autorizadas | Endpoints de catálogos, resultados agregados, detalle de acta, imágenes, cortes y descargas. Solo lectura, versionada, con caché. |
| **Backoffice de operación PREP** | CATD, CCV, Coordinación de Operación, DEOE, Informática | Recepción/acopio, digitalización, registro de imágenes, revisión de calidad, captura, verificación, validación, incidencias, consulta de actas, bitácoras y reportes operativos. |
| **Captura y verificación redundante** | Capturistas, verificadores, validadores, coordinadores | Asignación automática de actas, doble captura, comparación automática, tercera captura ante discrepancias, envío a validación, bloqueo tras publicación. |
| **Módulo de imágenes y actas** | Todos según rol | Almacenamiento de imágenes, miniaturas, visor, control de calidad, hash SHA-256, asociación a casilla, estado, origen (CATD/Casilla), control de integridad y cadena de custodia. |
| **Catálogos electorales** | Administradores | Entidades, distritos locales, municipios, secciones, casillas, tipos de casilla, tipos de acta, modalidades, elecciones, partidos, coaliciones, candidaturas comunes e independientes, catálogo de actas esperadas. |
| **Publicación y empaquetado** | Coordinación de Operación / Informática | Generación de cortes, cálculo de agregados, publicación de datos e imágenes, generación de ZIP/CSV Formato 18.5, LEEME, hashes y registro de versiones. |
| **Validación y contabilización** | Validadores, coordinadores | Reglas de “Excede lista nominal”, “Todos ilegibles y/o sin dato”, actas fuera de catálogo, formatos de inconsistencia, actas no contabilizadas y autorización excepcional. |
| **Usuarios, roles y auditoría** | Administrador del sistema | Roles y permisos, MFA, sesiones, bitácora de acciones, auditoría inmutable, separación de funciones, bloqueo de edición tras publicación. |
| **Monitoreo y operación** | DevOps / SRE | Métricas, logs, alertas, respaldos, continuidad, tareas programadas, colas, salud del sistema y reportes de disponibilidad. |
| **Módulo de simulación y pruebas** | QA / equipo de proyecto | Carga de paquetes CSV simulados, ejecución de simulacros, validación de conciliaciones, generación de cortes de prueba y comparación contra resultados esperados. |
| **Integración PREP Casilla / CRID / escáneres** | Servicios externos autorizados | API segura para recepción de imágenes y metadatos desde la app móvil o equipos de digitalización, con reintentos, idempotencia y verificación de integridad. |

### 2.2 Funcionalidades que NO deben quedar ambiguas

- **Captura redundante:** primera captura por un capturista; segunda captura automática por otro sin ver la primera; si coinciden, concluye; si no coinciden, tercera captura sin acceso a las anteriores; si la segunda y tercera coinciden, concluye; si no, pasa a Validación.
- **Publicación inmediata e irreversible:** al concluir captura y verificación, los datos e imágenes se publican automáticamente dentro del horario autorizado; después **no se puede modificar** la información.
- **Reglas de contabilización:** `CONTABILIZADA=1` solo para actas válidas; no contabilizar actas que exceden lista nominal o con todos los campos ilegibles/vacíos; capturarlas y publicarlas igualmente.
- **MR/RP en Diputaciones:** separar mayoría relativa y representación proporcional; RP solo en casillas especiales; los agregados de pantalla deben distinguir MR y MR+RP; no duplicar votos en tablas MR.
- **Participación ciudadana:** usar lista nominal de actas contabilizadas; incluir casillas especiales según nivel y tipo de elección (Gubernatura: entidad; Diputaciones MR: distrito y entidad; RP: entidad; Ayuntamientos: municipio y entidad); para porcentajes, **truncar a cuatro decimales**, nunca redondear.
- **Actas fuera de catálogo:** registrarlas y publicarlas con tratamiento separado; no forman parte de actas esperadas.
- **Inconsistencias:** sin acta por paquete no entregado, casilla no instalada, paquete entregado sin bolsa/sobre, divergencia letra-número, cantidad solo en letra o solo en número.
- **Cortes:** al menos **tres actualizaciones por hora** de datos, imágenes y bases de datos; cada corte debe tener fecha/hora, versión y hash; la última actualización y cierre se sujetan al acuerdo del Consejo General.
- **Base de datos descargable:** formato Formato 18.5, con nomenclatura oficial, CSV UTF-8, catálogo de candidaturas, `LEEME.txt`, catálogo territorial y hash verificable.
- **Diferencia entre datos:** `TOTAL_VOTOS_ASENTADO` solo se publica en la base de datos descargable; no debe usarse para calcular agregados del portal; los agregados usan el total calculado.
- **Imágenes:** cada acta publicada debe mostrarse simultáneamente con sus datos y su código de integridad/hash.

---

## 3. Arquitectura propuesta

### 3.1 Stack recomendado

Se recomienda reutilizar el stack disponible en el entorno institucional (Laravel 13 + Livewire 4 + Tailwind 4, PHP 8.6+), con estas piezas:

| Capa | Tecnología propuesta | Motivo |
|---|---|---|
| Backend / API | Laravel 13, PHP 8.6+, Sanctum | Framework ya disponible, ecosistema maduro, colas, auditoría y permisos. |
| Panel interno | Livewire 4 + Blade + Tailwind + Alpine.js | Rapidez de desarrollo, componentes interactivos, bajo costo de mantenimiento. |
| Portal público | Blade/Livewire o SPA ligera (Vue 3 + Inertia) + Tailwind + Leaflet/MapLibre | SEO y accesibilidad; mapas y filtros; versiones web/móvil y modo oscuro. |
| Base de datos transaccional | PostgreSQL 16 o MySQL 8/MariaDB (según estándar institucional) | Integridad referencial, transacciones, restricciones, índices. |
| Caché / colas | Redis + Laravel Horizon | Publicación de cortes, generación de CSV/ZIP, procesos de imágenes y tareas asíncronas. |
| Almacenamiento de objetos | S3 compatible (MinIO) o almacenamiento institucional | Imágenes de actas, paquetes ZIP/CSV, versiones inmutables, hashes. |
| Servidor web / proxy | Nginx + PHP-FPM | Rendimiento y control de estáticos. |
| Observabilidad | Logs estructurados + Prometheus/Grafana o herramienta institucional + Sentry | Monitoreo de jornada, errores, latencia y capacidad. |
| Pruebas | PHPUnit/Pest, Playwright, k6/JMeter, herramientas OWASP | Funcional, E2E, carga, seguridad y accesibilidad. |
| CI/CD | Git + pipeline institucional (GitLab CI/GitHub Actions/Jenkins) | Despliegues reproducibles, ambientes y control de cambios. |

### 3.2 Decisión clave: separar lectura pública de escritura transaccional

Para soportar la jornada electoral sin afectar la captura:

1. **Base transaccional (OLTP):** captura, verificación, validación, estados e imágenes.
2. **Proceso de publicación:** cada corte calcula agregados y genera una **base de lectura pública** (tablas materializadas, archivos JSON/CSV y caché) versionada por corte.
3. **Portal público y API:** leen únicamente de la base/caché de publicación, nunca de las tablas de captura.
4. **Almacenamiento de objetos:** imágenes y paquetes descargables con nombres versionados y hash SHA-256.

Esto permite escalar el portal con réplicas de lectura/CDN y mantener la captura aislada. El portal debe seguir funcionando aunque falle un componente de escritura.

### 3.3 Entornos

- **Local / desarrollo:** datos simulados, sin acceso a información real.
- **Pruebas / QA:** datos simulados y paquetes de `PREP/*.zip`; ambiente para pruebas funcionales y de integración.
- **Simulacros:** ambiente equivalente a producción, con datos de prueba y URLs autorizadas para simulacros.
- **Producción:** acceso restringido, MFA, auditoría, monitoreo 24/7 en jornada, respaldos y plan de continuidad.
- **Contingencia / DR:** réplica o recuperación documentada; dos CCV previstos en Morelia y plan de continuidad.

---

## 4. Modelo de datos inicial

### 4.1 Catálogos

- `entidades` (id, clave, nombre, abreviatura)
- `distritos_locales` (id, entidad_id, número, nombre, cabecera)
- `municipios` (id, entidad_id, clave, nombre)
- `secciones` (id, entidad_id, distrito_id, municipio_id, número)
- `casillas` / `catalogo_casillas` (clave_casilla, entidad, distrito, municipio, sección, id_casilla, tipo_casilla, ext_contigua, ubicacion_casilla, lista_nominal, modalidad, estatus)
- `elecciones` / `cargos` (gubernatura, diputaciones locales, ayuntamientos, otros)
- `partidos`, `coaliciones`, `candidaturas`, `candidaturas_comunes`, `candidaturas_independientes`
- `tipos_acta` (MR, RP)
- `tipos_documento` (acta, formato de inconsistencia, control de ausencia)

**Regla crítica:** el catálogo debe estar completo y conciliado con el selector, mapas y resultados. En los datos de prueba se detectó que falta el municipio **ID 24 CHERÁN** (112 en catálogo vs 113 en interfaz). El sistema debe validar cobertura y bloquear publicaciones con catálogos inconsistentes.

### 4.2 Núcleo transaccional

- `actas_esperadas` (una por casilla/elección; incluye MR/RP según corresponda)
- `actas` (registro de la actuación; estado, origen, timestamps, identificación QR, observaciones)
- `actas_imagenes` (ruta/objeto, hash SHA-256, mime, tamaño, calidad, versión, origen CATD/Casilla, fecha de acopio)
- `capturas` (acta_id, usuario_id, intento, datos JSON normalizados, totales, discrepancias, fecha)
- `verificaciones` / `comparaciones` (resultado de comparar capturas; regla de aceptación)
- `validaciones` (usuario validador, autorización coordinador, tipificación, resolución)
- `incidencias` (tipo, descripción, evidencia, estado)
- `estados_acta` / historial de estados
- `bitacora_acopio`, `empaquetado`, `movimientos_catd`

### 4.3 Publicación y auditoría

- `cortes_publicacion` (fecha_hora, número de corte, estado, hash de paquete)
- `resultados_agregados` (elección, nivel, territorio, candidatura/opción, votos calculados, porcentaje, actas, participación, corte)
- `resumen_eleccion` (actas esperadas, registradas, fuera de catálogo, capturadas, contabilizadas, no contabilizadas, porcentajes, totales)
- `archivos_publicados` (tipo, nombre, ruta, hash, tamaño, corte)
- `auditoria` (usuario, acción, entidad, datos antes/después, IP, fecha)
- `usuarios`, `roles`, `permisos`, `sesiones`

### 4.4 Máquina de estados del acta

```text
esperada
  → acopiada (recibida en CATD)
  → digitalizada (imagen registrada)
  → capturada_1
  → capturada_2 / capturada_3
  → verificada
  → (si discrepa) en_validacion
  → contabilizada / no_contabilizada / fuera_catalogo / inconsistencia
  → publicada
  → empaquetada / archivada
```

Reglas:

- No se puede retroceder de `publicada` a edición.
- Toda transición queda auditada con usuario, fecha y motivo.
- La captura 2 y 3 son ciegas (no muestran capturas previas).
- La publicación de datos e imágenes es atómica por acta.
- Un acta no contabilizada puede publicarse, pero no suma a agregados.

---

## 5. Fases del proyecto y cronograma

**Supuesto:** inicio efectivo el 4 de enero de 2027, con jornada electoral el 6 de junio de 2027. El calendario debe ajustarse a los hitos del Plan de Implementación del PREP y a la firma del instrumento jurídico con el tercero (prevista para febrero de 2027).

| Fase | Periodo | Objetivo | Entregables principales |
|---|---|---|---|
| **0. Descubrimiento y arranque** | 28 dic 2026 – 15 ene 2027 | Cerrar alcance, requisitos, arquitectura y equipo. | Documento de alcance, backlog priorizado, diccionario de datos, arquitectura, plan de pruebas, matriz de riesgos, repositorio y ambientes base. |
| **1. Base técnica y catálogos** | 18 ene – 5 feb 2027 | Proyecto base, autenticación, roles, catálogos y carga de datos simulados. | Laravel base, CI/CD, esquema de BD, importadores CSV, catálogos, CRUD administrativo, diseño visual inicial basado en plantillas INE. |
| **2. Núcleo operativo PREP** | 8 feb – 26 feb 2027 | Flujo completo de acopio, digitalización, captura redundante, verificación, validación e incidencias. | Backoffice CATD/CCV, visor de actas, motor de asignación, comparación de capturas, validación, auditoría, bitácoras. |
| **3. Pipeline de publicación** | 1 mar – 19 mar 2027 | Agregados, cortes, base de datos Formato 18.5, hashes y API pública. | Motor de agregación, generador ZIP/CSV/LEEME, versionado de cortes, API de consulta, pruebas de conciliación con CSV simulados. |
| **4. Portal público** | 22 mar – 9 abr 2027 | Portal de resultados conforme al Manual PREP 2027 y plantillas INE. | Inicio, guía, consultas por cargo, filtros, mapas, Tu Sección, visor de actas, descargas, modo oscuro, móvil, accesibilidad, ayuda. |
| **5. Integración y pruebas funcionales** | 12 abr – 30 abr 2027 | Integrar PREP Casilla/CRID/escáneres, ejecutar pruebas funcionales y de seguridad. | Integraciones, pruebas E2E, carga, seguridad, accesibilidad, corrección de hallazgos H-01 a H-10, informe de pruebas funcionales. |
| **6. Simulacros y endurecimiento** | 3 may – 21 may 2027 | Simulacros, capacidad, continuidad, UAT con COTAPREP. | Reportes de simulacros, pruebas de estrés/carga, DR, runbooks, manuales de usuario y operación, capacitación. |
| **7. Estabilización y salida a producción** | 24 may – 4 jun 2027 | Congelamiento, réplica de producción, ensayo general y go/no-go. | Checklist go/no-go, datos y catálogos congelados, monitoreo activo, plan de guardia, respaldos verificados. |
| **8. Operación de jornada y cierre** | 6 jun – 13 jun 2027 | Operar el PREP el día de la jornada y cierre. | Centro de monitoreo, cortes publicados, atención de incidentes, cierre de publicación, empaquetado, informe post-mortem. |

### 5.1 Hitos de control (gates)

- **Gate 0 (15 ene):** alcance y arquitectura aprobados por DEOE/Coordinación de Informática/COTAPREP.
- **Gate 1 (5 feb):** catálogos y carga simulada funcionando; diseño UI validado.
- **Gate 2 (26 feb):** flujo de captura redundante demostrable end-to-end con datos simulados.
- **Gate 3 (19 mar):** paquete Formato 18.5 generado y conciliado contra los CSV de referencia.
- **Gate 4 (9 abr):** portal público navegable con datos simulados y criterios de auditoría cubiertos.
- **Gate 5 (30 abr):** pruebas funcionales, carga y seguridad aprobadas; hallazgos críticos cerrados.
- **Gate 6 (21 may):** simulacros exitosos y runbooks aprobados.
- **Gate 7 (4 jun):** go/no-go para producción.

---

## 6. Plan de pruebas y aseguramiento de calidad

### 6.1 Pruebas por nivel

- **Unitarias:** reglas de negocio, cálculos, estados, validaciones.
- **Funcionales/Feature:** flujos de captura, verificación, validación, publicación y permisos.
- **E2E (Playwright):** recorridos de portal, backoffice y PREP Casilla simulado.
- **Integración:** API, almacenamiento de imágenes, colas, generación de CSV/ZIP, hashes.
- **Datos:** conciliación automática de totales, actas, participación y agregados contra los CSV simulados y el informe de auditoría.
- **Carga y estrés:** simulación de jornada con múltiples capturistas, cortes cada 20 minutos (mínimo 3/hora) y picos de consulta pública.
- **Seguridad:** OWASP ASVS, revisión de autenticación/autorización, manejo de sesiones, carga de archivos, rate limiting, cabeceras, TLS, secretos, logs y pruebas autorizadas de penetración.
- **Accesibilidad:** WCAG 2.2 AA, navegación por teclado, lectores de pantalla, contraste, tamaño de texto, modo claro/oscuro.
- **Compatibilidad:** navegadores modernos, escritorio y móvil, resoluciones diversas.
- **Continuidad:** respaldo/restauración, conmutación, recuperación ante fallas y operación degradada.

### 6.2 Casos de prueba obligatorios derivados de la auditoría

| ID | Caso | Criterio de aceptación |
|---|---|---|
| CP-01 | Actas por ubicación: Gubernatura 3, Diputaciones 29, Ayuntamientos 112 | Explicar y mostrar claramente modalidades especiales/MR anticipadas/RP; sin diferencias injustificadas. |
| CP-02 | Cobertura municipal | Selector, mapa, catálogo y resultados con el mismo universo; corregir o justificar CHERÁN (ID 24). |
| CP-03 | Gubernatura votos acumulados | Texto incluye territorio estatal y extranjero; no incluye no registradas ni nulos. |
| CP-04 | Diputaciones MR/RP | Tabla principal MR; resumen general MR+RP; etiquetas claras; sin duplicar RP. |
| CP-05 | Ventajas distritales/municipales | Etiqueta “en los que cada opción lleva ventaja”; manejo de empates y distritos/municipios sin datos. |
| CP-06 | Porcentajes | Cuatro decimales truncados, no redondeados; método documentado. |
| CP-07 | Totales CSV vs pantalla | Coincidencia exacta para Gubernatura 117,385; Diputaciones 106,765 (MR+RP) y 105,611 MR; Ayuntamientos 109,903. |
| CP-08 | Contabilización | `CONTABILIZADA=1`, actas no contabilizadas, excede lista nominal, todos ilegibles, fuera de catálogo. |
| CP-09 | Captura redundante | Dos capturas iguales concluyen; discrepancia va a tercera; segunda/tercera iguales concluyen; si no, validación. |
| CP-10 | Publicación inmutable | Tras publicar, el acta y sus datos no pueden editarse; toda imagen y hash son verificables. |
| CP-11 | Formato 18.5 | Nombres, estructura, encabezados, tipos, BOM/UTF-8, ZIP global y por elección, LEEME y catálogo de candidaturas correctos. |
| CP-12 | Seguridad y continuidad | Controles OWASP, respaldos restaurables, monitoreo y plan de incidentes aprobados. |

---

## 7. Seguridad, integridad y operación

- **Control de acceso:** roles mínimos, MFA para perfiles críticos, principio de menor privilegio, separación de funciones (quien captura no valida, quien valida no publica sin autorización).
- **Integridad:** hash SHA-256 de cada imagen y paquete; bitácora inmutable; auditoría de cambios; verificación de hashes en publicación y descarga.
- **Cifrado:** TLS en tránsito; cifrado en reposo para BD, objetos y respaldos.
- **Protección de la información:** ambientes separados; datos reales nunca en desarrollo; permisos de acceso a imágenes; registro de consultas sensibles.
- **Disponibilidad:** redundancia, monitoreo, alertas, colas con reintentos, respaldos automáticos, pruebas de restauración y plan de continuidad.
- **Cadena de custodia:** registro de origen, recepción, transformación, publicación y empaquetado de cada acta.
- **Cumplimiento:** alineación con Anexo 13, Anexo 18.5, PTO, acuerdos del Consejo General y lineamientos del INE; conservar evidencia y versiones.

---

## 8. Equipo y roles sugeridos

| Rol | Dedicación | Responsabilidad |
|---|---|---|
| Líder de proyecto / analista funcional | 1 | Coordinación con IEM/COTAPREP, alcance, backlog, actas y aceptación. |
| Arquitecto / líder técnico | 1 | Arquitectura, estándares, revisión de código, decisiones técnicas. |
| Desarrollador backend (Laravel) | 2 | API, dominio, captura, verificación, publicación, integraciones. |
| Desarrollador frontend | 1–2 | Portal público, backoffice, componentes, accesibilidad, mapas. |
| QA / pruebas | 1 | Plan de pruebas, automatización, conciliación de datos, simulacros. |
| DevOps / SRE | 0.5–1 | CI/CD, ambientes, monitoreo, respaldos, continuidad y jornada. |
| Seguridad de la información | 0.5 | Revisión de controles, pruebas autorizadas, cumplimiento. |
| Diseño UX/UI | 0.5 | Adaptación de plantillas INE, accesibilidad, guías visuales. |
| Enlace institucional / DEOE / Informática | Según disponibilidad | Validación normativa, catálogos oficiales, coordinación con tercero y COTAPREP. |

---

## 9. Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
|---|---|---|
| Retraso en contratación o definición del tercero | Alto | Iniciar base técnica y catálogos con datos simulados; acordar alcance y propiedad intelectual desde el día 1. |
| Cambios normativos o del PTO | Medio | Arquitectura parametrizable; control de versiones de reglas; revisión periódica con DEOE/COTAPREP. |
| Catálogo territorial incompleto o no oficial | Alto | Validaciones de cobertura; catálogo oficial congelado antes de abril; prueba CHERÁN y conciliación municipio-selector-mapa. |
| Integración tardía con PREP Casilla/CRID/escáneres | Alto | Definir API e idempotencia temprano; mocks y pruebas de contrato; hitos de integración en abril. |
| Alta carga el día de la jornada | Alto | Base de lectura separada, caché, CDN, pruebas de carga, escalado horizontal y plan de contingencia. |
| Defectos de seguridad o pérdida de integridad | Alto | Revisión OWASP, auditoría, hashes, MFA, ambientes aislados, pentest autorizado y respaldos. |
| Datos simulados tratados como reales | Medio | Marca visible de “datos de prueba” en todo el portal y archivos; bloqueo de datos reales en QA. |
| Falta de tiempo para simulacros | Medio | Congelar alcance en abril; priorizar MVP operativo; ensayos semanales desde mayo. |
| Dependencia de una sola persona | Medio | Documentación, revisión cruzada, estándares de código y transferencia de conocimiento. |

---

## 10. Primeros pasos inmediatos (siguientes 2 semanas)

1. **Confirmar alcance y gobierno:** reunión con DEOE, Coordinación de Informática y COTAPREP para definir si este desarrollo es del tercero, interno o complementario; acordar responsable, presupuesto, plazos y aceptación.
2. **Cerrar requisitos:** revisar a fondo PTO, Manual PREP 2027, Formato 18.5/18.10, Plan de Implementación y auditoría v3.0; convertir hallazgos H-01 a H-10 en historias de usuario y criterios de aceptación.
3. **Congelar el modelo de datos:** documentar diccionario de datos a partir de `LEEME.txt` y CSV de `PREP/*.zip`; definir catálogos y reglas de agregación; validar con el área técnica.
4. **Crear el repositorio y los ambientes:** ramas, CI/CD, entorno local, QA y simulacros; configuración de secretos; carga de datos simulados.
5. **Construir el esqueleto técnico:** Laravel + Livewire + Tailwind, autenticación/roles, layout base del portal y del backoffice, importador de catálogos.
6. **Prototipo vertical (vertical slice):** cargar un paquete simulado, mostrar una vista de Gubernatura y una vista de captura/verificación de un acta; demostrar generación de un CSV Formato 18.5 mínimo.
7. **Definir plan de pruebas y matriz de trazabilidad:** requisito → módulo → caso de prueba → evidencia; agendar Gate 0.

---

## 11. Criterios de éxito del proyecto

- El sistema opera el flujo completo del PTO con trazabilidad de cada acta, desde su recepción hasta su publicación y empaquetado.
- Los resultados del portal y de la base de datos coinciden exactamente con los cálculos oficiales y con los criterios del Anexo 18.5.
- El portal cumple el Manual PREP 2027 y las plantillas INE en escritorio, móvil y modo oscuro, con accesibilidad verificable.
- Los hallazgos de la auditoría del prototipo están cerrados o documentados con evidencia reproducible.
- Las pruebas funcionales, de carga, seguridad, continuidad y los simulacros son aprobados antes de la jornada electoral.
- Existe operación documentada, monitoreo, respaldos y capacidad de respuesta ante incidentes el 6 de junio de 2027.
