# Contrato común 0.3.0 — correcciones posteriores a la primera campaña

Esta revisión complementa la conciliación 0.2; prevalece para los puntos aquí
modificados. Conserva la selección `published_strict`/`screen_abc`, el dueño
Android de A/B/C, la continuación sin reinterpretación y la validación de
compilaciones. **No incorpora operaciones astronómicas ejecutables nuevas**:
continúan `moon.phase_at` y `sun_moon.daily_events`.

GPT-6 Luna (`gpt-6-luna`) es el modelo provisional por decisión del usuario.
Permanece configurable mediante `model` en la configuración privada. No se
habilita generación, no se despliega y no se comparan otros modelos en esta etapa.
La primera campaña y sus calificaciones se conservan sin cambios.

## Conocimiento, capacidad y navegación son contratos separados

| Registro | Contenido y autoridad | Efecto |
| --- | --- | --- |
| Conocimiento de Android | `docs/asistente-astronomico/catalogo-funcional-android.json`: 75 fichas propiedad de Android, consumidas directamente, sin copia independiente. | Permite explicar y recomendar una función aunque el asistente no la ejecute. |
| Operaciones del asistente | `assistantOperationCatalog()`: exactamente dos IDs, dominio, parámetros, cantidades y límites. | Sólo estos servicios pueden ejecutarse; el modelo no crea proveedores. |
| Acciones por compilación | Registro autenticado y aprobado de la futura integración Android. | Una funcionalidad conocida, versión mínima o `versionCode` declarado no habilitan navegación. |

El catálogo oficial revisionado **2026-12-05.1**, esquema 1, contiene 75 fichas
de Aquellas Lunas 1.1.2/25, con el componente Wear 0.26-watchface-push/26.
Android es su propietario. El backend valida el documento, lo indexa en memoria
por ID y nunca lo edita ni mantiene otra lista con sus textos. Ver la
[referencia humana original](catalogo-funcional-android.md) y el
[procedimiento de incorporación](incorporacion-catalogo-android.md).

La recuperación pondera `name`, `aliases`, `example_questions`, ruta de acceso,
controles e información. Desambigua contexto de widgets y nombres como las
trayectorias planetarias del mapa frente a Trayectorias del Sol y la Luna.
Se envían **hasta cuatro fichas** por consulta, con sus requisitos y limitaciones;
si un nivel predeterminado resulta insuficiente puede incluirse Nivel de uso.
Las condiciones no se eliminan para acortar el prompt. No se envían fuentes ni
rutas internas del código. El enum de IDs de la salida estructurada se restringe
a las fichas seleccionadas; sin fichas permite sólo la lista vacía.

`minimum_level`, opciones ocultas, claves de política y requisitos pertenecen
al propietario. El backend los conserva y describe como valores predeterminados:
la app confirma su política vigente, datos, permisos y capacidades. No confunde
mínimo acumulativo con acceso comprobado; una versión distinta de la auditada
es desconocida, no una prueba de ausencia. Distingue móvil y Wear, el carácter
local de Trayectorias y la bandera separada de Comentarios.

La compilación 25 **no implementa el registro del asistente**. La navegación
existente del catálogo sólo acredita sus flujos internos. `common_action_ids`
y `operation_candidates` son referencias informativas, no registros ejecutables.
Las recomendaciones devuelven `action_available:false` y `action_id:null`;
ni la versión declarada ni un nivel o lista de acciones de entrada habilitan nada.

Los cinco enlaces heredados del laboratorio se identifican como
`platform:web_prototype`. No son acciones nativas verificadas. El código no
convierte el `proposed_action_id` del inventario en permiso de navegación.
El backend sólo deriva índices y fichas seleccionadas en memoria; no genera un
segundo catálogo ni un snapshot de ayuda mantenido desde web.

La ayuda determinista de avisos se arma con los pasos de `settings.notifications`
del propietario: categoría **Salidas de la Luna**, permiso de notificaciones,
configuración de Android y alarmas exactas cuando se ofrecen. Nunca activa una
suscripción ni afirma que la app carezca de avisos. Para otras preguntas, el
modelo recibe sólo las fichas pertinentes y sus restricciones; su nueva redacción
aún requiere comprobarse en una generación futura autorizada.

La asociación de las dos operaciones a `sky.day.open` es determinista. Tras responder,
el texto orienta a Eventos › El cielo hoy. Para «próximo eclipse visible», sin
operación habilitada, se prioriza Eventos › Eclipses frente a teoría genérica.
No se ejecutan búsquedas de eclipses ni se inventa su resultado.

## Intención privada v2 y selección de datos

Schema exacto: [prototype-intent-v2.json](schemas/prototype-intent-v2.json).
El contexto v1 no cambia. Nuevos campos requeridos:

- `schema_version:2`.
- `feature_ids`: hasta tres IDs del catálogo de conocimiento; no son acciones.
- `unavailable_reason`: `none`, `outside_coverage`, `operation_unavailable` o
  `phase_day_policy_pending`. El nuevo `kind:unavailable` no admite tareas.
- Por tarea, `requested_fields`: selección cerrada. Fase: `phase` y/o
  `illumination`; cruces: `sun.rise`, `sun.set`, `moon.rise`, `moon.set`.
  Debe corresponder a los cuerpos seleccionados. Permite pedir salida del Sol
  y puesta de Luna sin agregar sus contrapartes.

Ejemplo: salida lunar mañana:

```json
{
  "schema_version": 2,
  "kind": "calculation",
  "unavailable_reason": "none",
  "explanation": "",
  "feature_ids": ["sky.day.open"],
  "article_search_terms": [],
  "article_ids": [],
  "action_ids": [],
  "tasks": [{
    "operation_id": "sun_moon.daily_events",
    "time_basis": "civil_day",
    "instant": null,
    "date": null,
    "day_offset": 1,
    "bodies": ["moon"],
    "requested_fields": ["moon.rise"]
  }],
  "clarification": {"question": "", "options": []}
}
```

El plan privado declara `operation_version:2` para transportar la selección;
los perfiles científicos siguen candidatos, sin equivalencia Android aprobada.
El backend puede mostrar datos adicionales en diagnóstico del proveedor, pero
la respuesta humana sólo expresa las cantidades solicitadas. En interpretaciones
v1 grabadas se conservan los campos originales y una adaptación explícita agrega
las selecciones históricas. Cuando la pregunta pide sólo salida o sólo puesta,
el compositor recorta esa selección antes de formatear. No se editan los archivos
históricos ni se atribuye la adaptación a una nueva interpretación del modelo.

El esquema móvil sigue propuesto en protocolo 1, todavía sin implementar. Antes
de publicarlo debe incorporar estos campos y las variantes por estado de forma
coordinada: no enviar un DTO ampliado a un cliente estricto viejo.

## Dominio y presentación determinista

El modelo recibe el catálogo de operaciones y el dominio UTC
`[1900-01-01T00:00:00Z,2101-01-01T00:00:00Z)`. Las fechas civiles deben caber
completamente en esa cobertura. Conserva el observador fijo, límites numéricos,
UTC exacto a segundos, IANA, hasta dos tareas y offsets civiles −366..366.
Una fecha fuera del dominio recibe indisponibilidad; preguntar su hora no lo
resuelve. El código mantiene las validaciones y un control conservador de
referencias temporales claras, incluso al reproducir una aclaración antigua.
Esto no reemplaza el análisis temporal completo del modelo.

Un día omitido produce una explicación con fechas vecinas válidas, sin llamada
al motor ni reparación con IA. La duración del día se calcula con sus extremos
IANA; se explica un día corto/largo sin sumarle 86400 s. No se presupone que todos
los cambios sean de una hora. Las fechas u horas inválidas y fallos técnicos tienen
textos cerrados, sin códigos, stack, nombres de proveedor o menciones a adaptadores.
Las trazas siguen disponibles sólo en el diagnóstico privado.

Las operaciones pendientes orientan a funciones existentes cuando corresponde.
Una pregunta fuera de ámbito conserva el rechazo y no obtiene acciones por una
coincidencia de palabras. Las referencias editoriales y cualquier texto citado
siguen siendo datos no confiables.

## Cruces diarios: investigación y alcance mejorado

Se revisaron, **sólo por lectura**, las implementaciones del propietario:
`Api/Kernel.php`, `Api/SpecializedService.php`, `Events/DailyEventFinder.php`,
`Lunar/Facade/DailyAstronomyFacade.php`, `Lunar/Facade/FacadeSupport.php`,
`Lunar/LunarDayCalculator.php`, `Lunar/SolarDayCalculator.php` y
`Lunar/MoonVisibilityProvider.php`.

| Operación existente del propietario | Resultado investigado | Decisión |
| --- | --- | --- |
| `daily` | Ya expone `visibility_intervals` por cuerpo, además de las primeras salidas/puestas. | Usar estos datos, sin otra búsqueda ni operación ejecutable del asistente. |
| `daily-events` | Devuelve sólo primer rise/set y culminación; umbral de altura genérica distinto. | No suplanta el contrato de limbo superior ni completa la lista. |
| `scientific-batch` | Lista cerrada de métodos; no permite invocar `MoonVisibilityProvider.dailyEvents`. | No intentar clases/métodos arbitrarios ni ampliar su allowlist. |
| `MoonVisibilityProvider.dailyEvents` | Existe búsqueda de todos los cruces, pero no está expuesta por ese contrato público. | No copiarla ni modificar el motor. |

Los intervalos lunares de `daily` se forman con **todos** los eventos de
`LunarDayCalculator`. El adaptador valida fecha, bordes `[inicio,fin)`, orden,
no superposición y consistencia con los primeros cruces. Traduce los extremos
interiores de los intervalos a cruces, sin recalcular astronomía. Un extremo
recortado a medianoche no se convierte en un evento; un primer cruce explícito
justo en el inicio se conserva. La evidencia permite expresar multiplicidad,
estado inicial y ausencia de un tipo de cruce para ese modelo AC.

Los intervalos solares se reconstruyen a partir de los **primeros** cruces y la
posición al inicio del día. Permiten distinguir continuidad sobre/bajo el
horizonte cuando ambos cruces son nulos y el intervalo es toda la fecha o está
vacío. **No aportan una lista solar completa** en casos de multiplicidad. No se
completa esa lista con muestreo, posiciones sueltas ni una fórmula nueva.

Esta interpretación enriquecida sólo se aplica al perfil observado
`model:AL-specialized-preserved-v1`, `engine:1.0.0`. Si faltan intervalos o el
modelo no está reconocido, los nulos se mantienen desconocidos. No se asume una
nueva equivalencia porque cambie el proveedor o la versión. Datos incoherentes
se rechazan con un mensaje breve; las otras tareas útiles pueden conservarse.

Perfil diagnóstico nuevo: `ac_daily_intervals_diagnostic_v2`; resultado común
**partial**, `equivalence_validated:false`. Metadatos por campo:

| Campo | Significado |
| --- | --- |
| `requested_fields` | Cantidades que el usuario pidió. |
| `field_states` | `available`, `available_partial`, `confirmed_absent`, `unavailable`. Una lista vacía sólo prueba ausencia con el estado explícito correspondiente. |
| `horizon_states.initial_state` | `above`, `below` o nulo cuando falta evidencia. |
| `horizon_states.day_state` | Continuidad sobre/bajo el horizonte, cambios o desconocido. |
| `horizon_states.all_crossings_available` | Completo para los intervalos lunares de AC; falso para el resumen solar. |
| `requested_coverage` / `effective_coverage` | Extremos UTC del día y cobertura conocida, sin inventar completitud Android. |
| `civil_day_duration_seconds` | Duración real del día de la consulta. |

No se homologan el radio lunar 1737,4 km/refracción estándar de este servicio y
las convenciones Android de radio/refracción/densidad. No se atribuye al modelo
IA la fase, los horarios, los estados del horizonte ni el calendario IANA.

## Propuesta de fase representativa: pendiente de revisión

No se adopta una convención nueva ni se ejecuta automáticamente otra operación.
El corte mantiene la fase para un instante preciso. Para una fecha sin hora,
`phase_day_policy_pending` orienta a Hoy, sin inventar mediodía ni encadenar
aclaraciones inútiles. Una solicitud explícita de instante puede pedir la hora
que falte. La detección determinista cubre expresiones claras; otras requieren
validar en una futura generación el comportamiento de las instrucciones.

**Propuesta para revisar:** usar como referencia visual el punto medio temporal
entre el inicio y el fin del día civil, declarado al usuario. En un día de
23/25 horas no equivale necesariamente a las 12:00 del reloj. Comparar también
sectores de fase al inicio y al último instante del día: si difieren, informar
que durante esa fecha cambia el sector en lugar de presentar una etiqueta única.
Un evento principal exacto no es una transición del sector; su instante sólo se
incluiría mediante la política canónica de eventos que se apruebe, no interpolando
ni inventando una raíz.

Alternativas: mostrar un intervalo de iluminación/sectores sin etiqueta única,
o reutilizar exactamente el criterio de Hoy Android después de auditarlo. Falta
decidir hora/criterio, precisión, sectores, transición, mensajes, proveedor y
DTO. La propuesta requeriría un modo de día y una versión de contrato aprobados;
**no está activa** en `moon.phase_at` ni amplía las dos operaciones actuales.

## Recuperación editorial y procedencia

Se conserva el exportador v2 validado, visible y publicado para AL. La búsqueda
reutiliza su normalización y pondera título (8), tema editorial asignado (6),
resumen (3) y palabra clave (4). Los temas no se infieren ni se escriben. La
clasificación `direct`/`complementary` exige evidencia; términos amplios sólo en
palabras clave no bastan para recomendar una lectura. Se prioriza no enlazar
antes que llenar cupos con artículos secundarios.

Se examina el tema completo de la pregunta, sin consumir el límite con las
primeras palabras de un ataque. Para recuperación se omiten bloques de código,
citas con instrucciones y vocabulario operativo del ataque. Esta limpieza no
es una barrera de seguridad: el prompt trata pregunta/artículos como datos, y
el despachador continúa cerrado. Los términos del modelo no sustituyen el tema
original; una búsqueda posterior se ancla a éste. Un ID editorial explícito se
resuelve por ID publicado, no por palabras residuales como «esté» o «oculto».

Las referencias incluyen `selection_source:model|backend_post_search` y
`relevance:direct`. IDs válidos pero poco pertinentes se pueden descartar sin
perder la explicación. Se registran los IDs descartados en el diagnóstico.
Canonical/slug/título se construyen desde el snapshot, sin URLs del modelo.
No hay embeddings, índice vectorial ni llamadas nuevas de IA.

## Contabilidad general

El ledger conserva formato v1 y **todos los registros anteriores**. Nuevos
recibos incluyen costo exacto en nano-USD, redondeo conservador a micro-USD,
categorías de tokens y revisión tarifaria. Las lecturas no migran ni reescriben
registros; importes previos y su redondeo siguen comprometiendo presupuesto.

Se distinguen entrada ordinaria, entrada leída de caché, escritura de 30 min,
escritura de 12 h y salida. El razonamiento integra la salida y no se cobra otra
vez. Se exige una tarifa explícita para cada categoría; las referencias del
repositorio no aprueban generación. La reserva usa la tarifa de entrada más
alta entre las categorías aprobadas más toda la salida máxima.

La aritmética requiere enteros PHP de 64 bits. Las tarifas aceptadas deben ser
exactamente representables en nano-USD/token; no se redondean precios de forma
implícita. Inconsistencias de categorías, TTL desconocido o uso faltante retienen
la reserva. Un timeout, crash, gasto que exceda límites o reserva incierta bloquean
nuevas generaciones hasta conciliación; no se libera por reloj ni se reintenta.

Bloqueo de archivo y reemplazo atómico con flush/sync mantienen las reservas
fuera del HTTP. Idempotencia por ID/hash; finalizar dos veces no suma dos cargos.
`committed_nano_usd` cuenta cada solicitud una sola vez, con su costo o reserva
pendiente; un costo conocido que no pudo cerrarse no se suma otra vez como
reserva entera. El costo exacto y el compromiso redondeado son magnitudes distintas.
No se presume un límite estricto del proyecto OpenAI.

Referencias primarias consultadas sin API de generación:
[contabilidad de caché](https://developers.openai.com/api/docs/guides/prompt-caching)
y [tarifas de Luna](https://developers.openai.com/api/docs/models/gpt-6-luna).

## Transferencia y validación

Android deberá revisar el schema v2, cantidades seleccionadas, motivos de
indisponibilidad, mensajes temporales, recomendaciones informativas frente a
acciones verificadas y procedencia editorial. Los perfiles diarios de Android
seguirán obteniendo listas/estado de sus servicios; el diagnóstico AC no los
reemplaza. Ver [lista de traslado](cambios-android-0.3.md).

La [reproducción determinista](correcciones-0.3/README.md) conserva los veinte
JSON de Luna y los datos de motor de la campaña. No genera respuestas nuevas,
no modifica los originales ni asigna nuevas calificaciones. Prompt, pertinencia
propuesta por el modelo, nuevos campos y consumo/latencia necesitarán otra
consulta real **sólo cuando se autorice**; esta tarea no la inicia.
