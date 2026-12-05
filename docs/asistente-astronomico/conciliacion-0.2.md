# Conciliación común 0.2.0 — revisión Android del 05/12/2026

Esta revisión sustituye las ambigüedades de 0.1.0. Se incorporan las observaciones
C1–C11 de [revision-android.md](revision-android.md), cuyo texto se conserva sin
alterar. Protocolo móvil sigue propuesto en versión 1: no hay cliente publicado
compatible. El prototipo privado no implementa ese transporte ni autentica APKs.

## Decisiones incorporadas

| Revisión | Decisión de contrato y alcance |
| --- | --- |
| C1 | `events.published` significa catálogo **published_strict**: sólo SQLite/hosting publicado compatibles. Nuevo ID propuesto `events.screen`, política **screen_abc**, reproduce la selección de pantalla y puede incluir cálculo nativo. `events.lunar_cards` es composición interna, no intercambio de tarjetas Compose. Fases/edad futuras deben elegir `published_strict`, `screen` o `calculated`; no inferir esa política por nombre de operación. Ninguna operación de eventos se implementa en el prototipo. |
| C2 | No reconstruir lo que A/B/C descartó. Fuente, cobertura efectiva, revisión o trazas desconocidas son nulas con advertencia; ERROR/NONE no se transforma en parcial útil ni vacío completo. Sólo segmentos y filas realmente conservados pueden publicarse. UUID, event_key, modelo y raíz/revisión del perfil deben capturarse antes de una proyección que los pierda. |
| C3 | Para el corte inicial, precisión de transporte en segundos UTC exactos; fracciones/nanosegundos se rechazan. Una IANA autoritativa: `observer.timezone`. Fecha civil y ventana UTC resuelta son diferentes. Días omitidos son estado/error explícito, nunca otro día normalizado. El ejemplo parcial se lleva a 1999/2000, dentro del dominio de consulta, con cobertura local menor. API histórica de segundos requiere envolvente y recorte al intervalo original cuando se amplíe precisión en el futuro. |
| C4 | Autorizar compilaciones por coincidencia exacta de producto móvil/módulo/paquete/código/revisión/certificado verificado. Una versión mínima sólo orienta actualización. No confundir Wear y móvil. Separar capacidad estática, datos locales aptos y coordinador híbrido capaz de alcanzar hosting. Los móviles 24 y 25 no tienen registro del asistente. El laboratorio no suplanta esa verificación: sólo muestra un plan Android hipotético. |
| C5 | Schema real del intérprete privado en `includes/assistant/contracts.php`, exportado como fixture en `schemas/prototype-intent-v1.json`; validador PHP añade consistencia semántica, cardinalidad y límites. Se congela también contexto del piloto. El transporte móvil completo aún requiere sus uniones discriminadas/schema por respuesta/resultado/estado antes de habilitarlo; ejemplos no acreditan serializadores Android. |
| C6 | Continuación móvil como parche `task_replacements` con `continuation_id`, identidad/revisión del plan, contexto y reemplazos por task_id. No hay texto terminal, reenvío de pendientes, ni arrays vacíos que borren éxitos/acciones/artículos. Android es único compositor de un plan local/mixto. Replay del mismo POST devuelve el mismo parche; exclusión atómica por plan/tarea evita doble intento aunque cambie continuation_id. El laboratorio evalúa por separado y **no implementa** esta continuación ni presume equivalencia AC. |
| C7 | Excluir tareas A/B/C de continuación inicial. Sólo cálculo local puro con perfil compatible aprobado podría continuar una vez por error recuperable y plazo vigente; nunca por vacío, parámetros, cancelación o caducidad. Fuentes intentadas reportadas por cliente no autorizan otro cálculo. En el prototipo todos los planes hipotéticos llevan `fallback_allowed:false`. |
| C8 | `ContentSnapshot.article(id: Long)` **ya existe**. Conectar lookup existente → slug vigente → token/lector. Referencia única en `articles[]`, de donde cliente deriva su acción; no duplicarla en `actions[]`. Revisión v2 AL opaca por igualdad. Una ausencia local no prueba retirada; posible revalidación condicional única que eluda la guarda de 12 h sólo en el caso acordado. Backend usa snapshot validado AL y búsqueda por términos, no la pregunta conversacional entera como AND. |
| C9 | La bandera administrativa no es una autorización breve. Sólo una respuesta explícita de availability vigente puede extenderla; un resultado de consulta no la renueva. Ordenar revisiones monotonamente sólo para availability, descartar revocaciones/habilitaciones viejas y no confundirlas con revisiones editoriales opacas. Pausa de presupuesto deja cerrar planes sin OpenAI; baja administrativa corta nuevas ejecuciones. Bootstrap compatible puede permanecer accesible en `verification_required`, con sus propios límites; no mostrarlo como permiso para gastar. Ningún endpoint público se implementa aquí. |
| C10 | Bootstrap futuro: no replay de secretos por UUID. Si se pierde una credencial emitida y sólo quedó su hash, se necesita **emisión nueva** tras atestación fresca, con límites; el ID viejo sólo puede informar estado sin devolver Bearer. Formato de hash/vínculo y replay privado móvil queda pendiente de fixtures conjuntas antes de implementarlo. El laboratorio usa sesión/CSRF administrativos existentes, sin Google Integrity ni otra identidad. |
| C11 | Corte privado: una única llamada Responses por envío; sin repair loop, herramientas, conversación previa ni aclaración libre de segundo turno. Una respuesta ambigua pide aclaración; reformular es otra consulta independiente. Guardar contexto de prueba en sesión hasta diez minutos; borrar al consultar/limpiar tras caducidad. Ledger conserva sólo IDs/hash/modelo/estado/uso/costo, sin preguntas o ubicación. Recolección editorial permanente y política de retención móvil quedan diferidas. |

## Metadatos y estados

Un resultado futuro identifica dueño lógico, fuente real nullable, política,
perfil, versión de operación, dominio de consulta, cobertura efectiva conocida,
modelo y revisiones disponibles. Distintos son: cobertura física del motor,
intervalo civil, rango que permite una pantalla y cobertura de un catálogo.
`attempted_sources:null` significa desconocido; `[]` sólo se usa si se sabe que
no se intentó ninguna. La ausencia de un dato lleva motivo/advertencia.

Para un `complete` vacío se debe haber completado la búsqueda y su cobertura.
Los enum operativos no se deducen de texto de error. Antes de integrar Android,
congelar DTO de COMPLETE/PARTIAL/ERROR/NONE y su adaptación en la frontera que
todavía conoce event_key, segmentos y modelos. No modificar A/B/C para lograr
la paridad documental ni repetir su recorrido en PHP.

En el laboratorio el proveedor real siempre se identifica como hosting/AC
cuando se solicita evaluación; el plan previsto para Android se muestra aparte.
La fase usa un perfil diagnóstico instantáneo. Horarios usan el resumen AC de
primeras salidas/puestas: `partial`, cobertura efectiva nula y motivo
`full_crossing_list_and_initial_state_unavailable`. No se inventan estado
inicial, multiplicidad, ausencia de cruce ni paridad de refracción/radio lunar.
La [documentación del prototipo](prototipo.md) detalla la implementación.

## Discrepancias/decisiones pendientes

- DTO diario Android de listas/estado inicial: refracción escalada por densidad,
  radio ecuatorial lunar y umbral por crepúsculo. AC tiene cálculo interno de
  cruces completos en `MoonVisibilityProvider`, pero su endpoint `daily` no lo
  expone y `daily-events` también resume primeros cruces con otra semántica.
  Habilitar el perfil común exige una tarea posterior del propietario, sin
  copiar aquí la búsqueda ni modificar motores en este prototipo.
- Adaptación Android de procedencia antes de proyectar `PhaseEvent`,
  `EventSelection`, `EventAnswer` e histórico. Validar bordes de segundos,
  familias/objetivos, error frente a parcial y event_key; no fabricar datos.
- Schemas móviles completos, variantes HTTP, parche por tarea, carreras entre
  availability/consulta y garantías atómicas de continuación. Sólo el schema
  de intención/contexto privados tiene validador ejecutable en esta etapa.
- Tolerancias y sectores de fase, redondeos y convenciones por perfil. No se
  habilitó ningún reemplazo Kotlin/PHP como equivalente científicamente.
- Autenticación APK, emisión/rotación/expiración de credenciales, atestación y
  hash de bytes/headers/proxy requieren acuerdo y pruebas; no se implementa
  Play Integrity ahora.
- Fuente confiable de crédito/recarga, límite de cuenta OpenAI, política de
  retención/publicación y registros editoriales reales. Un GET de modelos no
  verifica permisos de generación, saldo ni compatibilidad del schema.

Los enlaces internos de `revision-android.md` pertenecen al repositorio Android
original; se conservan como evidencia, no como rutas locales de la web.
