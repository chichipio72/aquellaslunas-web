# Catálogo funcional de Aquellas Lunas Android

Revisión **2026-12-06.1**, esquema **1**, 75 funcionalidades y superficies. La auditoría funcional de base corresponde a Android **1.1.2 / 25**, paquete `com.aquellaslunas.app`, y Wear **0.26-watchface-push / 26**. Código auditado en `7c577528474be5c36df4970d89f0c3839bde3049`, con línea base funcional `3bc355b479b361971012e8706ef59d2751f8874b`. La navegación ampliada corresponde a la compilación Debug detallada debajo.

Se contrastaron el árbol de producción, los textos de interfaz, los recursos empaquetados, el manifiesto y los contratos vigentes. Las rutas y acciones se describen desde el uso normal. Los títulos variables y los mandos que dependen del equipo se indican en su ficha. La evidencia es estática y se apoya en validaciones previas documentadas cuando existen. [Reglas Android](../../AGENTS.md) · [README de Android](../../README.md) · [Catálogo JSON](catalogo-funcional-android.json).

Los mínimos indicados son los valores de fábrica de Básico, Fotografía y Completo. La política remota puede cambiar reglas registradas y ocultar opciones al volver a entrar a una pantalla. Guardar el nivel aplica la elección local y repone los filtros lunares iniciales. Ubicación, preferencias de observación, datos y permisos se evalúan por separado. Trayectorias es una capacidad local de los tres niveles. [Niveles de uso](../niveles-uso.md).

La navegación existente y las adaptaciones pendientes de la auditoría describen la línea base y la propuesta común. La clasificación de navegación de cada ficha describe la compatibilidad nativa de esta entrega. Las operaciones se conservan como inventario técnico. El asistente puede enlazar a **Salidas de la Luna** y explicar el procedimiento, mientras que el interruptor y el permiso pertenecen al flujo del teléfono. Las fichas de ayuda sin operación siguen siendo recuperables. [Navegación común](navegacion.md) · [Operaciones comunes](operaciones.md).

## Acciones nativas de navegación

Acciones de versión 1 en Debug móvil **1.1.2-assistant.3 / 27**, con registro de solicitudes `android-debug.2`. La clasificación junto a cada ficha indica si había navegación directa reutilizable, si necesitó una adaptación, si admite un contexto o si describe un control o superficie sin destino propio. En la tabla, `?` indica un campo opcional.

Las referencias estructuradas se evalúan en Android con la política efectiva y los requisitos de cada destino. Cuando el nivel es el único impedimento, la interfaz indica el mínimo aplicable y ofrece `settings.usage` v1. Los mínimos de fábrica de las fichas son informativos. [Integración de niveles y observación lunar](integracion-niveles-observacion-lunar-android.md).

| Acción | Parámetros | Restricciones |
| --- | --- | --- |
| `home.open` | — | Portada; conserva el reloj actual de Inicio. |
| `events.index` | — | Abre índice o pestaña permitida según el modo de navegación. |
| `explore.index` | — | Abre índice o pestaña permitida según el modo de navegación. |
| `sky.day.open` | date?, instant? | Fecha civil o UTC excluyentes. Exige el selector de fecha; el UTC también exige Recorrido. |
| `sky.night.open` | date? | La fecha de inicio de la noche conserva su etiqueta civil y exige el selector de fecha. |
| `calendar.open` | start_date?, selected_date? | La selección requiere inicio y debe caer dentro de sus 30 días. |
| `lunar_events.open` | start_date?, days?, event_id? | 1–366 días; período completo dentro de la pantalla. El UUID exige inicio y cobertura local. Los filtros guardados se conservan. |
| `eclipses.open` | event_id?, global_maximum_utc? | Se admiten juntos o ausentes. UUID y máximo deben coincidir en el catálogo local. Aplica la entrada de detalle con sus filtros. |
| `eclipses.simulation` | event_id | UUID de un eclipse con simulación incluida. El globo mantiene sus propios requisitos gráficos. |
| `sky_map.open` | instant?, target_id?, section? | Objetivos iniciales Sol, Luna y siete planetas. Urano y Neptuno requieren Con instrumentos. Secciones references, locate, visualization, time y trails; las dos últimas dependen de política. |
| `trajectories.open` | instant?, focus?, reference_timezone? | Foco sun o moon y zona IANA opcionales con instante. Fecha de pantalla de 1900 a 2050. |
| `planner.open` | instant? | Usa el observador actual como lugar de trabajo y el UTC indicado. |
| `photography.open` | instant?, target_ids? | Una lista de 1–5 IDs únicos (Luna y planetas) exige instante. Conserva equipo y preferencias. |
| `favorite_moon.open` | date?, time?, offset_seconds? | Fecha y hora juntas o ninguna. Offset explícito en horas repetidas y válido en la zona del lugar. Sólo vista previa. |
| `interactive_moon.open` | instant?, feature_id? | ID estable del atlas instalado. Si sólo se indica el rasgo, usa el reloj de la consulta. |
| `stations.open` | station?, start_date?, hours? | iss, tiangong o both, período 12, 24 o 48 h. El reloj orbital sigue separado. |
| `trivias.open` | — | Abre la partida existente. |
| `content.search` | query? | Texto de búsqueda de hasta 120 caracteres; no abre enlaces externos. |
| `content.open` | article_id, slug?, catalog_revision? | ID entero de artículo publicado y presente en la copia actual. Resuelve el slug local; el slug indicado es orientativo. |
| `content.topic` | topic_id | ID de tema en el catálogo editorial instalado. |
| `settings.open` | — | Abre Ajustes. |
| `settings.location` | section? | automatic o manual para desplazar a la subsección. Abrir no solicita GPS ni guarda lugares. |
| `settings.usage` | — | Despliega Nivel de uso. |
| `settings.appearance` | — | Despliega Apariencia. |
| `settings.visibility` | — | Despliega Visibilidad. |
| `settings.privacy` | — | Despliega Privacidad. |
| `settings.updates` | — | Despliega Datos y actualizaciones; no inicia una descarga. |
| `settings.notifications` | category? | Clave de categoría, por ejemplo moonrise. Despliega y desplaza a la fila, sin accionar el interruptor. |
| `comments.open` | — | Exige lectura válida y Comments habilitado. |
| `about.open` | — | Abre Sobre. |
| `about.features` | — | Abre Qué ofrece Aquellas Lunas. |
| `about.site` | — | Abre Acerca del sitio. |
| `about.credits` | — | Abre Fuentes y créditos. |
| `about.terms` | — | Abre Términos y condiciones (más o menos). |
| `about.watch_faces` | — | Exige elegibilidad de Wear según la detección existente. |
| `about.watch_faces.guide` | — | Exige elegibilidad de Wear y abre la guía incluida. |

[Compatibilidad web y validación Android](navegacion-interna-debug.md).

## Validación y transferencia

1. Android mantiene ambas representaciones y asigna una revisión nueva, con la compilación y revisión de código auditadas. Mantener el ID al renombrar una etiqueta y usar un ID del contrato o de la política vigente donde exista. Para una subfunción sin ID, usar un sufijo del destino existente sólo como clave de recuperación. Un ID de esta clase no crea una acción. Añadir campos opcionales es compatible; un cambio incompatible requiere acordar otro `schema_version`.
2. Validar el JSON con `python -m json.tool docs/asistente-astronomico/catalogo-funcional-android.json`. Comprobar IDs únicos y una ficha Markdown por ID, misma revisión y mismo número de fichas. Usar el comprobador siguiente y `git diff --check`. Contrastar las fichas cambiadas con el control y su callback, recursos, permisos y accesos aplicados al abrir. Verificar referencias a los catálogos comunes, acceso efectivo, nomenclatura y ausencia de rutas privadas o datos sensibles.
3. Transferir **`catalogo-funcional-android.json`** y **`catalogo-funcional-android.md`** juntos a `docs/asistente-astronomico/` del proyecto web, desde un commit Android identificado. Verificar SHA-256 de origen y destino, revisión y versión de esquema. El Markdown sirve de referencia humana, incluso si los enlaces a código no se resuelven en el checkout web. Web consume el JSON como fuente Android, sin editar una copia paralela. Las correcciones vuelven a Android y se transfieren con nueva revisión. El empaquetado de un futuro backend debe mantener el catálogo fuera de rutas públicas.
4. Para recuperar contexto en PHP, indexar `features` por `id`, buscar en `name`, `aliases` y `example_questions`, y usar `access_path` para desambiguar nombres reutilizados. Pasar sólo fichas pertinentes y las condiciones necesarias para contestar. Conservar el ID para referenciar el resultado. `navigation.common_action_ids` y `assistant.operation_candidates` se cruzan con el registro aprobado de la compilación; el catálogo no ejecuta nada ni reemplaza la verificación de acceso. Los campos `sources` y rutas internas son para auditoría y no son necesarios en el contexto del modelo.

Este comprobador se puede ejecutar desde el directorio `docs/asistente-astronomico` en Windows PowerShell. Valida que las fichas humanas conserven los campos del JSON y que sus referencias al contrato sigan existiendo.

```powershell
@'
import json, re
from pathlib import Path

def read(name):
    return Path(name).read_text(encoding="utf-8")

data = json.loads(read("catalogo-funcional-android.json"))
assert data["schema_version"] == 1
markdown = read("catalogo-funcional-android.md")
assert f'**{data["catalog_revision"]}**' in markdown
assert f'{len(data["features"])} funcionalidades' in markdown
heads = list(re.finditer(r"^### (.+) \(`([a-z0-9_.-]+)`\)$", markdown, re.M))
features = {entry["id"]: entry for entry in data["features"]}
assert len(features) == len(data["features"]) == len(heads)
assert {head[2] for head in heads} == set(features)
actions = set(re.findall(r"^\| `([^\n`]+)` \|", read("navegacion.md"), re.M))
actions.update(re.findall(r"`(help\.widgets\.[a-z_]+)`", read("navegacion.md")))
operations = set(re.findall(r"^\| `([^\n`]+)` \|", read("operaciones.md"), re.M))
native = data["navigation_catalog"]
registered = native["actions"]
assert set(native["legacy_request_actions"]) <= set(registered)
table = markdown.split("## Acciones nativas de navegación", 1)[1].split("## Validación y transferencia", 1)[0]
assert set(re.findall(r"^\| `([a-z0-9_.]+)` \|", table, re.M)) == set(registered)
for i, head in enumerate(heads):
    item = features[head[2]]
    assert item["name"] == head[1], item["id"]
    end = heads[i + 1].start() if i + 1 < len(heads) else len(markdown)
    block = markdown[head.end():end]
    availability, navigation = item["availability"], item["navigation"]
    values = [item[k] for k in ("purpose", "information", "access_path")]
    values += [availability["requirements"], availability["limitations"]]
    values += [navigation["existing"], navigation["pending"]]
    for field in ("steps", "controls", "example_questions", "aliases"):
        values += item[field]
    values += availability["policy_keys"] + list(availability.get("control_defaults", {}))
    values += navigation["common_action_ids"] + item["assistant"]["operation_candidates"]
    assert all(value in block for value in values), item["id"]
    assert set(navigation["common_action_ids"]) <= actions, item["id"]
    category = native["classifications"][navigation["classification"]]
    assert f"**Clasificación de navegación.** {category}." in block, item["id"]
    proposed = navigation["native_actions"]
    assert bool(proposed) == (navigation["classification"] != "not_destination"), item["id"]
    for link in proposed:
        identifier = link["action_id"]
        assert identifier in registered and identifier in block, item["id"]
        assert link["action_version"] == registered[identifier]["version"], item["id"]
    assert set(item["assistant"]["operation_candidates"]) <= operations, item["id"]
    assert set(item["evidence"]) <= set(data["sources"]), item["id"]
print(f"{len(features)} fichas coherentes")
'@ | python -
```

## Límites y pendientes de confirmación

- No se comprobó en un dispositivo la política remota activa en el momento de la consulta. Los niveles y los controles publicados aquí describen el APK auditado y la regla de actualización que aplica el teléfono.
- El alcance de cobertura de un lugar, fecha, tiempo meteorológico, edición editorial, estación o eclipse depende de los datos reales del dispositivo. No se hicieron consultas de producción ni se certificó paridad astronómica con la web.
- En Wear están pendientes la distribución real del candidato y la comprobación en relojes físicos de entrega, activación, opciones del editor y compatibilidad por modelo. Última recepción no demuestra que la carátula esté activa ni que sus datos sean vigentes.
- Los textos del sistema para agregar widgets, notificaciones, permisos y selector de carátulas cambian según launcher, Android, idioma y equipo. Las etiquetas citadas del catálogo pertenecen a Aquellas Lunas; la posición de esos mandos del sistema queda por confirmar según el dispositivo.
- La columna de adaptación identifica parámetros y focos aún no conectados para el asistente. No hay registro del asistente en la compilación auditada. Las acciones y operaciones del contrato común siguen siendo candidatas.

## Inicio

### Inicio (`home.open`)

Portada para consultar el cielo del lugar guardado. Resume el cielo actual, la noche, próximas fases y acontecimientos. Puede mostrar avisos y contenido educativo.

**Dónde.** Inicio

**Cómo usarlo.**

- Tocá Inicio en la barra de navegación.
- Consultá la hora y el lugar del encabezado. Tocá el lugar para abrir Ajustes si querés cambiarlo.
- Usá Actualizar datos locales cuando esté disponible para recalcular el resumen.

**Controles.** Actualizar datos locales

**Preguntas.** ¿Dónde veo un resumen de mi cielo? · ¿Cómo vuelvo a la pantalla inicial?

**También se busca como.** portada · pantalla inicial · resumen de hoy

**Disponibilidad.** Desde Básico por defecto. Ubicación confirmada para el cielo. Los cálculos básicos son locales; avisos, clima y algunos catálogos tienen datos propios. Usa la hora actual y la ubicación activa. Los bloques pueden depender de la política remota o de datos disponibles.

**Claves de acceso.** `screen.home`

**Clasificación de navegación.** Directa existente. `home.open`.

**Navegación actual.** HOME: sin parámetros. Los enlaces internos conservan Inicio como origen.

**Acciones del contrato.** `home.open`. Mapear destino raíz; usar Hoy o Noche para una fecha anterior.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Inicio](#fuente-home)

### Título variable del aviso (`home.notices`)

Leer avisos públicos relevantes cuando el sitio los publica. Texto y, cuando está incluido y validado, enlace para ampliar.

**Dónde.** Inicio › aviso al comienzo del contenido cuando existe uno vigente

**Cómo usarlo.**

- Leé el aviso. Si ofrece enlace, tocá su texto para abrir el destino indicado.

**Controles.** —

**Preguntas.** ¿Por qué aparece un mensaje arriba en Inicio? · ¿Dónde veo un aviso del sitio?

**También se busca como.** anuncio · comunicado · mensaje de inicio

**Disponibilidad.** Desde Básico por defecto. Configuración remota y última publicación válida. Abrir el enlace puede requerir conexión. El título es editorial y cambia según el aviso, no hay un rótulo fijo Avisos de Inicio. Sólo se muestran avisos aplicables y vigentes.

**Claves de acceso.** `home.notices`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** El título es editorial y cambia según el aviso. Sólo se muestran avisos aplicables y vigentes.

**Acciones del contrato.** `home.open`. Abrir Inicio si corresponde. No emitir avisos ni inventar uno vigente.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Avisos públicos](#fuente-notices)

### EL CIELO HOY (`home.today`)

Leer la situación de la Luna de un vistazo. Fase, iluminación, posición en palabras, próxima visibilidad, salidas y puestas y acontecimientos destacados cuando corresponden.

**Dónde.** Inicio › EL CIELO HOY

**Cómo usarlo.**

- Mirá PRÓXIMA VISIBILIDAD y PRÓXIMA SALIDA Y PUESTA.
- Tocá la campana junto a la salida si aparece para abrir Notificaciones. Usá el enlace a El cielo hoy para ampliar.

**Controles.** PRÓXIMA VISIBILIDAD · PRÓXIMA SALIDA Y PUESTA · Salida · Puesta · ACONTECIMIENTOS DESTACADOS

**Preguntas.** ¿A qué hora sale la Luna? · ¿Dónde dice si la Luna está arriba del horizonte?

**También se busca como.** Luna de hoy · orto · ocaso · iluminación

**Disponibilidad.** Desde Básico por defecto. Lugar guardado; cálculo local. Algunos destacados dependen del catálogo. Los próximos cruces buscan hoy y mañana. Puede faltar un cruce o un cálculo. Más información depende de home.lunar-details, oculto de fábrica.

**Claves de acceso.** `home.today` · `home.lunar-details` (oculto)

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:day desde la tarjeta si está permitido; campana abre Ajustes con Notificaciones expandida.

**Acciones del contrato.** `sky.day.open` · `settings.notifications`. Usar Hoy por fecha sólo si se conserva el lugar y la fecha de la respuesta.

**Operaciones candidatas.** `moon.phase_at` · `moon.naked_eye_visibility` · `sun_moon.daily_events`

**Evidencia.** [Inicio](#fuente-home)

### El cielo esta noche (`home.tonight`)

Encontrar un resumen de lo que conviene mirar de noche. Inicio y fin de la noche, objetos destacados, encuentros y nubosidad si hay pronóstico.

**Dónde.** Inicio › El cielo esta noche

**Cómo usarlo.**

- Leé el resumen y sus horarios.
- Abrí el enlace a la pantalla de noche para explorar más detalles.

**Controles.** Lo mejor para mirar esta noche

**Preguntas.** ¿Qué puedo mirar esta noche? · ¿Dónde veo si estará nublado?

**También se busca como.** cielo nocturno · recomendaciones · pronóstico

**Disponibilidad.** Desde Básico por defecto. Lugar guardado; pronóstico con conectividad o copia útil. La noche en curso puede empezar la tarde anterior. Un destacado no garantiza visibilidad real.

**Claves de acceso.** `home.tonight`

**Clasificación de navegación.** Directa existente. `sky.night.open`.

**Navegación actual.** EVENTS:night desde Inicio sin fecha explícita.

**Acciones del contrato.** `sky.night.open`. Distinguir entrada normal de una fecha de noche resuelta.

**Operaciones candidatas.** `sky.night` · `weather.lunar_night_clouds`

**Evidencia.** [Inicio](#fuente-home)

### Cráteres para mirar esta noche (`home.craters`)

Elegir una formación lunar con luz rasante favorable. Cráter destacado, tamaño, hora orientativa y alternativas cuando existen.

**Dónde.** Inicio › Cráteres para mirar esta noche

**Cómo usarlo.**

- Leé la recomendación y tocá el acceso al cráter para abrir Luna interactiva centrada en él.

**Controles.** Explorar la Luna →

**Preguntas.** ¿Qué cráter me conviene mirar hoy? · ¿Cómo veo el cráter recomendado en el globo?

**También se busca como.** terminador · relieve lunar · cráter recomendado

**Disponibilidad.** Desde Completo por defecto. Lugar guardado, recomendación disponible y visor lunar accesible. La iluminación prevista no refleja nubes, relieve local ni disponibilidad del equipo.

**Claves de acceso.** `home.craters`

**Clasificación de navegación.** Contextual. `interactive_moon.open {"feature_id":"<id del atlas>","instant":"<UTC>"}`.

**Navegación actual.** EXPLORE:moon con instante, ID del rasgo y token local.

**Acciones del contrato.** `interactive_moon.open`. Validar ID del atlas, fecha y disponibilidad del visor.

**Operaciones candidatas.** `moon.atlas_and_recommendations`

**Evidencia.** [Inicio](#fuente-home)

### Próximas fases (`home.phases`)

Encontrar las siguientes fases principales. Nombre, fecha y hora local de cada fase; lectura temática cuando está disponible.

**Dónde.** Inicio › Próximas fases

**Cómo usarlo.**

- Leé la lista y tocá el icono Calendario solar y lunar para explorar fechas.
- Usá el libro cuando aparezca para abrir lecturas sobre el fenómeno.

**Controles.** Calendario solar y lunar · Leer sobre este fenómeno

**Preguntas.** ¿Dónde veo cuándo es la próxima Luna llena? · ¿Cómo encuentro las fases siguientes?

**También se busca como.** lunas nuevas · cuartos · calendario de fases

**Disponibilidad.** Desde Básico por defecto. Lugar para la hora local; catálogo o cálculo de respaldo según cobertura. Es una selección de próximas fases. La fase que se muestra ahora es un dato diferente.

**Claves de acceso.** `home.phases`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:calendar; enlace editorial por tema cuando hay artículos.

**Acciones del contrato.** `calendar.open` · `content.topic`. Validar contenido y destino; no reutilizar hora de otro lugar.

**Operaciones candidatas.** `moon.principal_phases`

**Evidencia.** [Inicio](#fuente-home)

### Lo próximo (`home.upcoming`)

Descubrir acontecimientos destacados cercanos. Tarjetas con horario, observabilidad y acciones elegibles según evento.

**Dónde.** Inicio › Lo próximo

**Cómo usarlo.**

- Tocá Información en una tarjeta para ampliar sin salir de Inicio.
- Usá Ir a Eventos lunares para ver el listado. Las acciones de cada tarjeta dependen del evento y del nivel.

**Controles.** Información · Ir a Eventos lunares · Leer sobre este fenómeno

**Preguntas.** ¿Dónde veo los próximos eventos del cielo? · ¿Cómo amplío un acontecimiento en Inicio?

**También se busca como.** agenda astronómica · lo que viene · próximos fenómenos

**Disponibilidad.** Desde Básico por defecto. Lugar guardado y catálogo o cálculo según familia. Resumen con criterios de selección y visibilidad. Una tarjeta ausente no prueba que no exista el fenómeno.

**Claves de acceso.** `home.upcoming`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:lunar por fecha y 30 días; fichas de eclipses por fecha o por UUID y máximo global en la acción de tarjeta.

**Acciones del contrato.** `lunar_events.open` · `eclipses.open` · `content.topic`. Validar referencias, período y elegibilidad antes de ofrecer una acción.

**Operaciones candidatas.** `events.lunar_cards`

**Evidencia.** [Inicio](#fuente-home)

### ¿SABÍAS QUE…? (`home.facts`)

Leer una curiosidad breve sobre el cielo. Texto editorial y, si existen, imagen y enlace a una lectura relacionada.

**Dónde.** Inicio › tarjeta de curiosidad

**Cómo usarlo.**

- Leé la curiosidad. Tocá el control para ver otra o el libro si hay una lectura relacionada.

**Controles.** Otra curiosidad

**Preguntas.** ¿Dónde leo un dato curioso? · ¿Cómo veo otro dato sobre el cielo?

**También se busca como.** datos curiosos · curiosidades · sabías que

**Disponibilidad.** Desde Básico por defecto. Copia editorial descargada; la imagen puede requerir conexión. Las curiosidades se eligen del catálogo y pueden repetirse al completar el ciclo.

**Claves de acceso.** `home.facts`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EXPLORE:content con slug y token si la curiosidad tiene lectura.

**Acciones del contrato.** `content.open`. Resolver el artículo vigente por ID antes de abrirlo.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Contenidos y Trivias](#fuente-editorial)

### TRIVIA (`home.trivia`)

Responder una pregunta del cielo desde Inicio. Opciones, acierto o error y explicación después de responder.

**Dónde.** Inicio › tarjeta de trivia

**Cómo usarlo.**

- Elegí una opción. Leé la corrección y pedí otra pregunta cuando esté disponible.

**Controles.** Otra pregunta

**Preguntas.** ¿Puedo responder una sola trivia? · ¿Dónde veo la explicación de mi respuesta?

**También se busca como.** pregunta del día · quiz · juego de astronomía

**Disponibilidad.** Desde Básico por defecto. Copia editorial local. Comparte el historial con Trivias. La explicación se revela después de responder.

**Claves de acceso.** `home.trivia`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EXPLORE:content con slug si hay lectura asociada.

**Acciones del contrato.** `trivias.open` · `content.open`. Para una partida usar su destino; no responder por la persona.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Contenidos y Trivias](#fuente-editorial)

## Eventos

### Eventos (`events.index`)

Encontrar las herramientas de fechas y acontecimientos. Accesos a Hoy, noche, calendario, eventos lunares y eclipses.

**Dónde.** Barra de navegación › Eventos

**Cómo usarlo.**

- En Índices, tocá una tarjeta. En Pestañas, elegí la pestaña de la herramienta.

**Controles.** El cielo hoy · El cielo esta noche · Calendario solar y lunar · Eventos lunares · Eclipses

**Preguntas.** ¿Dónde están los eclipses? · ¿Cuál es la sección para consultar fechas?

**También se busca como.** agenda · efemérides · pestaña Eventos

**Disponibilidad.** Todos los niveles. Sin permiso para abrir la sección; cada herramienta decide qué datos necesita. El menú respeta el nivel y la política. En Pestañas los rótulos pueden ser abreviados.

**Claves de acceso.** —

**Clasificación de navegación.** Directa existente. `events.index`.

**Navegación actual.** EVENTS:index en modo Índices; selección de sección en Pestañas.

**Acciones del contrato.** `events.index`. Respetar la modalidad guardada y filtrar destinos.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Navegación](#fuente-navigation)

### El cielo hoy (`sky.day.open`)

Explorar la Luna, el Sol y sus horarios para un día civil. Resumen lunar, horas de luz, salidas y puestas, acontecimientos, detalles como crepúsculos y pronóstico cuando hay datos.

**Dónde.** Eventos › El cielo hoy

**Cómo usarlo.**

- Consultá los horarios en la tarjeta y expandí sus detalles disponibles.
- Desde Fotografía podés elegir otra fecha cuando el control aparezca. El calendario también abre un día elegido. Desde Completo podés recorrer el día en el gráfico si está habilitado.

**Controles.** El cielo hoy · Hoy

**Preguntas.** ¿A qué hora amanece? · ¿Dónde veo cuánto dura el día?

**También se busca como.** hoy · amanecer · atardecer · crepúsculo · hora dorada

**Disponibilidad.** Desde Básico por defecto. Lugar guardado; geometría local. Pronóstico requiere red o copia útil. day.date y day.moon desde Fotografía; day.path desde Completo. Cruces pueden faltar por día polar; un día omitido es otro estado.

**Claves de acceso.** `screen.day` · `day.date` (Fotografía) · `day.moon` (Fotografía) · `day.path` (Completo) · `day.light` (Básico) · `day.events` (Básico) · `day.weather` (Básico)

**Clasificación de navegación.** Contextual. `sky.day.open`.

**Navegación actual.** EVENTS:day recibe fecha civil o instante UTC. Inicio y Calendario conservan sus entradas.

**Acciones del contrato.** `sky.day.open`. El instante exige acceso efectivo a Recorrido del Sol y la Luna y el mismo observador.

**Operaciones candidatas.** `sun_moon.daily_events` · `moon.phase_at` · `horizon.crossing_details` · `sun.transit_and_bands`

**Evidencia.** [El cielo hoy](#fuente-day)

### Hoy (`day.date`)

Volver a la fecha actual o elegir otra fecha en El cielo hoy. Cambia los horarios y resúmenes a la fecha seleccionada según el lugar.

**Dónde.** Eventos › El cielo hoy › fila de fecha, si aparece

**Cómo usarlo.**

- Tocá la fecha para cambiarla y Hoy para recuperar la fecha actual. También podés elegir un día desde Calendario solar y lunar.

**Controles.** Hoy

**Preguntas.** ¿Cómo veo el cielo de mañana? · ¿Cómo vuelvo al día de hoy?

**También se busca como.** selector de fecha · día siguiente · cambiar día

**Disponibilidad.** Desde Fotografía por defecto. Ubicación confirmada; relojes locales del lugar. El control propio depende de day.date. La entrada desde Calendario abre un día seleccionado mediante un flujo aparte.

**Claves de acceso.** `day.date`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:day con fecha desde Calendario. Selector intradiario de recorrido sólo si está habilitado.

**Acciones del contrato.** `sky.day.open` · `calendar.open`. El adaptador puede usar la fecha civil admitida y debe verificar políticas y lugar.

**Operaciones candidatas.** `sun_moon.daily_events`

**Evidencia.** [El cielo hoy](#fuente-day)

### Luz del día (`day.light`)

Entender horarios y duración de la luz para el lugar y fecha. Salida, puesta, duración del día, mediodía solar y detalles de crepúsculos o bandas de luz.

**Dónde.** Eventos › El cielo hoy › Luz del día

**Cómo usarlo.**

- Leé el resumen y la diferencia respecto de ayer. Elegí Para fotografía para Hora azul y Hora dorada, o Crepúsculos para los otros intervalos.

**Controles.** Luz del día · Duración del día · Mediodía solar · Para fotografía · Crepúsculos · Hora azul · Hora dorada

**Preguntas.** ¿Dónde veo la hora dorada? · ¿Cuánto dura el día y cuánto cambia respecto de ayer?

**También se busca como.** luz solar · mediodía · hora azul · horas de sol

**Disponibilidad.** Desde Básico por defecto. Lugar guardado; cálculo local. Horarios del horizonte calculado; el relieve, los edificios y las nubes pueden cambiar lo que ves. Los detalles pueden quedar sin datos en días especiales.

**Claves de acceso.** `day.light`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:day por fecha. Bloque sin foco externo.

**Acciones del contrato.** `sky.day.open`. Abrir por fecha, sin expandir el bloque desde una acción remota.

**Operaciones candidatas.** `sun_moon.daily_events` · `sun.transit_and_bands`

**Evidencia.** [El cielo hoy](#fuente-day)

### Recorrido del Sol y la Luna (`day.path`)

Seguir la altura de ambos astros a lo largo del día. Curvas, posición en el instante y comparaciones del recorrido ofrecidas por la pantalla.

**Dónde.** Eventos › El cielo hoy › Recorrido del Sol y la Luna

**Cómo usarlo.**

- Elegí Luna o Sol. Tocá un punto del gráfico o usá −15 min y +15 min. Leé la hora, altura y dirección y compará las referencias que figuran en la leyenda.

**Controles.** Recorrido del Sol y la Luna · Luna · Sol · −15 min · +15 min

**Preguntas.** ¿Cómo veo la altura del Sol a una hora? · ¿Dónde comparo el camino con otro día?

**También se busca como.** curva de altura · gráfico del Sol · recorrido diario · solsticio

**Disponibilidad.** Desde Completo por defecto. Lugar guardado y cálculo local. La altura del gráfico sigue el modelo de la pantalla. El recorrido no es el globo 3D de Explorar.

**Claves de acceso.** `day.path`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:day por fecha; selección intradiaria local.

**Acciones del contrato.** `sky.day.open` · `trajectories.open`. El instante exacto requiere entrada adicional en Hoy; Trayectorias tiene otra entrada prevista.

**Operaciones candidatas.** `sun_moon.altitude_profiles`

**Evidencia.** [El cielo hoy](#fuente-day)

### Qué sucede hoy (`day.events`)

Consultar acontecimientos de la fecha que se está viendo. Tarjetas con horarios, circunstancias y acciones cuando hay fenómenos según filtros de observación.

**Dónde.** Eventos › El cielo hoy › Qué sucede hoy

**Cómo usarlo.**

- Leé las tarjetas y usá Ver Eventos lunares → para ampliar la consulta. Si aparece Consultar visibilidad en Eclipses →, usalo para ir a Eclipses.

**Controles.** Ver Eventos lunares → · Consultar visibilidad en Eclipses →

**Preguntas.** ¿Qué fenómeno hay hoy? · ¿Cómo paso del aviso de eclipse a su visibilidad?

**También se busca como.** eventos del día · agenda de hoy · acontecimientos

**Disponibilidad.** Desde Básico por defecto. Lugar guardado y fuentes de eventos con cobertura para esa fecha. Distingue fecha sin acontecimientos de datos no disponibles. La selección admite la preferencia Simple vista o Con instrumentos.

**Claves de acceso.** `day.events`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:lunar desde la fecha consultada; EVENTS:eclipses desde la fecha cuando corresponde.

**Acciones del contrato.** `sky.day.open` · `lunar_events.open` · `eclipses.open`. Conservar la fecha civil y no adivinar un UUID a partir del título.

**Operaciones candidatas.** `events.lunar_cards`

**Evidencia.** [El cielo hoy](#fuente-day)

### Condiciones para observar (`day.weather`)

Consultar nubosidad y otras condiciones previstas para observar. Resumen de nubes y, donde aparece el detalle, pronóstico horario, probabilidad de precipitación y otras condiciones.

**Dónde.** Inicio, El cielo hoy o El cielo esta noche › bloque de pronóstico

**Cómo usarlo.**

- Leé el resumen y tocá Información del pronóstico. En el gráfico horario tocá una hora para consultar sus valores. Usá Datos y actualizaciones si querés pedir una revisión.

**Controles.** Información del pronóstico · Sobre el pronóstico · Pronóstico horario · Más condiciones y criterios

**Preguntas.** ¿Qué significa el porcentaje de nubes? · ¿Por qué no hay pronóstico para una fecha lejana?

**También se busca como.** meteorología · nubes · lluvia · cielo despejado · pronóstico

**Disponibilidad.** Desde Básico por defecto. Lugar guardado y pronóstico reciente descargado; conexión para actualizar. Es una estimación, separada del cálculo astronómico. Puede tener huecos o quedar desactualizado; la media nocturna usa sólo muestras disponibles. El bloque depende de la política del destino.

**Claves de acceso.** `day.weather` · `night.weather`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Bloque local de Hoy/Noche/Inicio. SETTINGS: con token de actualizaciones.

**Acciones del contrato.** `sky.day.open` · `sky.night.open` · `settings.updates`. Sin foco directo de hora o bloque verificado. Abrir destino padre o actualizaciones.

**Operaciones candidatas.** `weather.lunar_night_clouds`

**Evidencia.** [Meteorología](#fuente-weather)

### El cielo esta noche (`sky.night.open`)

Explorar una noche y sus oportunidades de observación. Anochecer, amanecer, destacados y encuentros. Según nivel y política, cráteres u objetos adicionales y detalles de oscuridad y presencia lunar.

**Dónde.** Eventos › El cielo esta noche. Pestaña Esta noche.

**Cómo usarlo.**

- Leé Lo mejor para ver esta noche y ampliá las fichas disponibles.
- Elegí la fecha si tenés el control. Abrí un cráter recomendado en Luna interactiva cuando aparezca.

**Controles.** Lo mejor para ver esta noche · Cráteres lunares

**Preguntas.** ¿Cuándo queda el cielo oscuro sin Luna? · ¿Por qué veo pocos planetas en esta pantalla?

**También se busca como.** esta noche · noche astronómica · ventana sin Luna · madrugada

**Disponibilidad.** Desde Básico por defecto. Lugar guardado. Geometría local; catálogo y pronóstico complementan. night.date desde Fotografía. night.craters, night.planets y night.stars desde Completo; night.details oculto de fábrica. Simple vista o Con instrumentos también afecta selección. Una noche puede pertenecer al día anterior.

**Claves de acceso.** `screen.night` · `night.date` (Fotografía) · `night.boundaries` (Básico) · `night.highlights` (Básico) · `night.encounters` (Básico) · `night.weather` (Básico) · `night.craters` (Completo) · `night.planets` (Completo) · `night.stars` (Completo) · `night.details` (oculto)

**Clasificación de navegación.** Contextual. `sky.night.open`.

**Navegación actual.** EVENTS:night conserva la etiqueta de noche que recibe. Las recomendaciones de cráter conservan sus entradas de atlas.

**Acciones del contrato.** `sky.night.open` · `interactive_moon.open`. El foco de un objeto o intervalo nocturno sigue pendiente.

**Operaciones candidatas.** `sky.night` · `objects.observability` · `moon.atlas_and_recommendations` · `weather.lunar_night_clouds`

**Evidencia.** [El cielo esta noche](#fuente-night)

### Esta noche (`night.date`)

Explorar otra noche y volver a la actual o próxima. Cambia la noche consultada conservando el lugar de observación.

**Dónde.** Eventos › El cielo esta noche › fila de fecha

**Cómo usarlo.**

- Tocá la fecha o usá Noche anterior y Noche siguiente. Tocá Esta noche para volver a la noche en curso o próxima.

**Controles.** Esta noche · Noche anterior · Noche siguiente

**Preguntas.** ¿Cómo elijo la noche de mañana? · ¿Por qué la madrugada aparece con la fecha anterior?

**También se busca como.** fecha nocturna · noche anterior · mañana a la noche

**Disponibilidad.** Desde Fotografía por defecto. Lugar guardado y zona del lugar; cálculo del intervalo local. La etiqueta de noche corresponde a su inicio. El control puede no aparecer por nivel o política; una fecha omitida no se sustituye silenciosamente.

**Claves de acceso.** `night.date`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Selector y botones del propio destino EVENTS:night.

**Acciones del contrato.** `sky.night.open`. La etiqueta de noche debe aplicarse al abrir; no convertirla en fecha de madrugada.

**Operaciones candidatas.** `sky.night`

**Evidencia.** [El cielo esta noche](#fuente-night)

### Lo mejor para ver esta noche (`night.highlights`)

Encontrar objetos destacados sin revisar todo el cielo. Sugerencias de objetos, horario, dirección o ventana según sus fichas de observación.

**Dónde.** Eventos › El cielo esta noche › Lo mejor para ver esta noche

**Cómo usarlo.**

- Consultá las sugerencias y ampliá una ficha cuando aparezca. La configuración Visibilidad permite incluir objetos para instrumentos en las listas que la aplican.

**Controles.** Lo mejor para ver esta noche

**Preguntas.** ¿Dónde miro para ver un objeto destacado? · ¿Qué pasa si no aparece ningún elegido?

**También se busca como.** recomendado para hoy · objetos destacados · qué observar · dirección

**Disponibilidad.** Desde Básico por defecto. Lugar guardado, efemérides y catálogo según objeto. La selección depende de condiciones calculadas y de la política; no incluye una comprobación de obstáculos o cielo despejado. Listas adicionales de estrellas/planetas son Completo por defecto.

**Claves de acceso.** `night.highlights`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Bloque local de EVENTS:night; destino general conserva su fecha de noche.

**Acciones del contrato.** `sky.night.open` · `settings.visibility`. Foco de objeto o tramo requiere adaptación; una recomendación no es una garantía.

**Operaciones candidatas.** `objects.observability`

**Evidencia.** [El cielo esta noche](#fuente-night)

### Cráteres lunares (`night.craters`)

Elegir un cráter interesante para esa noche. Formación recomendada y opciones alternativas en condiciones de iluminación favorables.

**Dónde.** Eventos › El cielo esta noche › Cráteres lunares

**Cómo usarlo.**

- Leé la recomendación y tocá el acceso al visor para centrar la formación.

**Controles.** Cráteres lunares

**Preguntas.** ¿Cómo encuentro los cráteres recomendados para otra noche? · ¿Se abre el cráter en el globo lunar?

**También se busca como.** cráter de la noche · relieve lunar · terminador

**Disponibilidad.** Desde Completo por defecto. Lugar confirmado, recomendación disponible y acceso efectivo a Luna interactiva. Puede faltar recomendación. La luz prevista describe la geometría lunar y no el estado del cielo desde tu lugar.

**Claves de acceso.** `night.craters`

**Clasificación de navegación.** Contextual. `interactive_moon.open {"feature_id":"<id del atlas>","instant":"<UTC>"}`.

**Navegación actual.** EXPLORE:moon con rasgo, instante y token de apertura.

**Acciones del contrato.** `interactive_moon.open`. Reusar entrada de rasgo y verificar acceso antes de ofrecerla.

**Operaciones candidatas.** `moon.atlas_and_recommendations`

**Evidencia.** [El cielo esta noche](#fuente-night)

### Detalles astronómicos (`night.details`)

Profundizar en los intervalos calculados de la noche cuando la política muestra la tarjeta. Oscuridad astronómica, tramos con Luna bajo el horizonte, crepúsculos y recorrido nocturno.

**Dónde.** Eventos › El cielo esta noche › Detalles astronómicos, sólo si aparece

**Cómo usarlo.**

- Abrí Detalles astronómicos y consultá Oscuridad con Luna bajo el horizonte o los cruces de Luna durante la noche.

**Controles.** Detalles astronómicos · Oscuridad astronómica · Oscuridad con Luna bajo el horizonte · Luna durante la noche

**Preguntas.** ¿Cómo veo el intervalo sin Luna? · ¿Por qué no encuentro Detalles astronómicos?

**También se busca como.** noche oscura · oscuridad astronómica · sin Luna · crepúsculo náutico

**Disponibilidad.** Oculto de fábrica. Lugar guardado; geometría local. Oculto en los valores incluidos de los tres niveles. La mera presencia del cálculo no implica que la tarjeta se pueda abrir. Una noche polar puede no tener el intervalo buscado.

**Claves de acceso.** `night.details`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Bloque interno de EVENTS:night, sin foco externo.

**Acciones del contrato.** `sky.night.open`. Abrir la pantalla general; sólo citar el control si la política actual lo permite.

**Operaciones candidatas.** `sky.night`

**Evidencia.** [El cielo esta noche](#fuente-night)

### Calendario solar y lunar (`calendar.open`)

Comparar la luz y las horas con Luna de los próximos días. Treinta fechas, figura lunar, franjas de día, crepúsculo y noche, y barras de Luna sobre el horizonte.

**Dónde.** Eventos › Calendario solar y lunar. Pestaña Calendario. También desde Próximas fases.

**Cómo usarlo.**

- Elegí el comienzo de la ventana o usá Hoy.
- Tocá una fila para ver Día seleccionado. Usá Ver día → para abrir El cielo hoy. El icono de información explica el gráfico.

**Controles.** Hoy · Cómo leer el gráfico · Día seleccionado · Ver día →

**Preguntas.** ¿Cómo interpreto las barras del calendario? · ¿Dónde veo las salidas de Luna de varias fechas?

**También se busca como.** calendario de luz · almanaque · gráfico lunar

**Disponibilidad.** Desde Básico por defecto. Lugar guardado y cálculo local. Ventana de 30 días civiles. Los cambios de hora pueden omitir o repetir una franja. El gráfico indica horizonte, no nubes.

**Claves de acceso.** `screen.calendar`

**Clasificación de navegación.** Contextual. `calendar.open`.

**Navegación actual.** EVENTS:calendar admite fecha inicial y otra seleccionada dentro de la ventana.

**Acciones del contrato.** `calendar.open` · `sky.day.open`. La fecha final de la ventana y los límites civiles deben ser válidos.

**Operaciones candidatas.** `sky.daylight_calendar`

**Evidencia.** [Calendario](#fuente-calendar)

### Eventos lunares (`lunar_events.open`)

Buscar fases y fenómenos lunares en un período. Fases, encuentros, eclipses, perigeos/apogeos, nodos, libraciones y oportunidades de observación como luz cenicienta.

**Dónde.** Eventos › Eventos lunares. También desde Lo próximo, widget mensual y avisos elegibles.

**Cómo usarlo.**

- Elegí inicio y cantidad de días, de 1 a 366.
- Tocá categorías para combinar filtros. Mantené pulsada una categoría para ver sólo esa. Mostrar todos recupera todas.
- Abrí Información o las acciones de la tarjeta que te interesa.

**Controles.** Hoy · Mostrar todos · Información sobre los eventos · Fases lunares · Perigeo y apogeo · Nodos lunares · Conjunciones · Luz cenicienta · Luna al amanecer/atardecer · Libraciones · Eclipses

**Preguntas.** ¿Cómo veo las fases lunares o los eclipses? · ¿Por qué no veo un perigeo en la lista?

**También se busca como.** fases · conjunciones · acercamientos · superluna · luz cenicienta · apogeo

**Disponibilidad.** Desde Básico por defecto. Lugar guardado. Datos instalados y cálculo para familias admitidas; parte del histórico puede necesitar red. Todos los filtros están en los tres niveles. Básico inicia con encuentros, fases y eclipses; Fotografía suma luz cenicienta y cercanías al Sol; Completo incluye todo por defecto. Guardar nivel restablece el conjunto. La falta de cobertura puede producir aviso o resultado parcial.

**Claves de acceso.** `screen.lunar`

**Clasificación de navegación.** Contextual. `lunar_events.open`.

**Navegación actual.** EVENTS:lunar recibe período e ID publicado si está en la copia local. Usa el mecanismo de foco existente.

**Acciones del contrato.** `lunar_events.open`. La tarjeta debe pasar la visibilidad efectiva. Los IDs calculados y las familias arbitrarias no se aceptan.

**Operaciones candidatas.** `events.published` · `events.lunar_cards`

**Evidencia.** [Eventos lunares](#fuente-events)

### Agregar al calendario (`lunar_events.open.calendar`)

Preparar un evento para guardarlo en la agenda del teléfono. Propuesta con título, horario y lugar según la ficha y el acontecimiento.

**Dónde.** Desde una tarjeta astronómica que ofrece Agregar al calendario

**Cómo usarlo.**

- Tocá Agregar al calendario y revisá la propuesta en la aplicación de calendario del teléfono.
- Confirmá allí si querés guardarla.

**Controles.** Agregar al calendario

**Preguntas.** ¿Cómo guardo un acontecimiento en mi agenda? · ¿Es lo mismo que activar la campana?

**También se busca como.** exportar evento · calendario de Android · agenda del teléfono

**Disponibilidad.** Desde Básico por defecto. App externa que acepte la propuesta. No requiere permiso de calendario directo de Aquellas Lunas. Sólo tarjetas elegibles. Guardar depende de la app de calendario y de tu confirmación. No activa una suscripción astronómica.

**Claves de acceso.** `screen.lunar`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Abre el editor de la agenda externa mediante un gesto local.

**Acciones del contrato.** `lunar_events.open`. Sólo explicar o guiar a la ficha. La exportación se confirma en el teléfono.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Eventos lunares](#fuente-events)

### Eclipses (`eclipses.open`)

Consultar cuándo ocurren y si se ven desde un lugar. Fechas, tipos, contactos, máximo, intervalo visible y magnitud u ocultación según corresponda. Incluye exploradores y mapas disponibles.

**Dónde.** Eventos › Eclipses. También desde tarjetas de eclipse.

**Cómo usarlo.**

- Elegí el intervalo y los filtros de tipo y visibilidad. El intervalo admite hasta cinco años.
- Abrí Información para ver contactos y qué parte queda sobre el horizonte. Usá los controles gráficos de la ficha si aparecen.

**Controles.** Información · Detalles y criterios · Disco solar oculto

**Preguntas.** ¿Cuándo hay un eclipse visible desde mi ciudad? · ¿Por qué el máximo figura bajo el horizonte?

**También se busca como.** eclipse lunar · eclipse solar · total · anular · parcial · contactos

**Disponibilidad.** Desde Básico por defecto. Lugar guardado para circunstancias locales. Catálogo incluido 1900–2050 con alternativa histórica cuando es compatible. Máximo global y visible localmente pueden diferir. El horizonte calculado no incluye nubes ni obstáculos. Para observar el Sol usá protección solar certificada.

**Claves de acceso.** `screen.eclipses`

**Clasificación de navegación.** Contextual. `eclipses.open`.

**Navegación actual.** EVENTS:eclipses abre listado o valida UUID y máximo global y enfoca su ficha.

**Acciones del contrato.** `eclipses.open`. Un eclipse sin coincidencia en la copia disponible queda sin enlace; la geometría de detalle conserva su control propio.

**Operaciones candidatas.** `eclipse.local_circumstances`

**Evidencia.** [Eclipses](#fuente-eclipse)

### Geometría del eclipse (`eclipses.open.geometry`)

Examinar cómo cambian discos o sombras a lo largo del eclipse. Diagrama local de discos solares o de Luna y sombra, con instante y puntos importantes; mapas globales en sus tarjetas.

**Dónde.** Eventos › Eclipses › tarjeta › control de geometría o mapa cuando aparece

**Cómo usarlo.**

- Abrí Geometría del eclipse y recorré los instantes con sus controles. Si hay mapa, abrilo y ampliá o desplazá la imagen.
- Volvé a la ficha para ver la visibilidad de tu lugar.

**Controles.** Geometría del eclipse

**Preguntas.** ¿Cómo veo cuánto se cubre el disco en una hora? · ¿Qué diferencia hay entre el mapa global y mi visibilidad?

**También se busca como.** diagrama · discos · sombra lunar · mapa NASA · explorador de eclipse

**Disponibilidad.** Desde Básico por defecto. Catálogo, lugar guardado y recursos de representación disponibles. Una imagen de mapa global no da el horario local. Geometría y mapa dependen del evento; la Simulación 3D es un visor independiente.

**Claves de acceso.** `screen.eclipses`

**Clasificación de navegación.** Contextual. `eclipses.open {"event_id":"<UUID>","global_maximum_utc":"<UTC>"}` abre la ficha y deja la selección del visor disponible en ella.

**Navegación actual.** Subvistas desde la ficha; la entrada contextual verificada abre la tarjeta por UUID y máximo global.

**Acciones del contrato.** `eclipses.open`. Abrir la ficha y dejar que la persona abra la representación.

**Operaciones candidatas.** `eclipse.local_circumstances`

**Evidencia.** [Eclipses](#fuente-eclipse)

### Simulación 3D (`eclipses.simulation`)

Explorar cómo cambia la visibilidad geográfica del eclipse. Globo y secuencia del eclipse solar o lunar. Los solares de 1900–2050 tienen datos locales para 340 eventos.

**Dónde.** Tarjeta de eclipse compatible › globo Simulación 3D

**Cómo usarlo.**

- Tocá el globo aunque la tarjeta esté cerrada.
- En el visor, mové la barra Hora UTC o usá Reproducir y Máximo según el simulador. Arrastrá y pellizcá para explorar el globo. Volvé con Atrás.

**Controles.** Simulación 3D · Reproducir · Máximo · Hora UTC · Capas y referencias

**Preguntas.** ¿Cómo veo la trayectoria del eclipse en el globo? · ¿Puedo simular uno que no se ve desde mi casa?

**También se busca como.** globo · animación · huella de la sombra · mapa 3D

**Disponibilidad.** Desde Básico por defecto. Datos incluidos y capacidades gráficas del equipo; no descarga la escena. Globo disponible por compatibilidad del eclipse, independientemente de su visibilidad local. El mapa geográfico no reemplaza los horarios de la ficha. En observación solar real usá protección certificada.

**Claves de acceso.** `screen.eclipses`

**Clasificación de navegación.** Contextual. `eclipses.simulation`.

**Navegación actual.** Acción interna desde tarjeta por UUID reconocido. Ruta y visor dependen de solar/lunar.

**Acciones del contrato.** `eclipses.simulation`. Reutilizar la misma comprobación de compatibilidad y ofrecer la ficha si falla el visor.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Simulación 3D](#fuente-simulation)

## Explorar

### Explorar (`explore.index`)

Encontrar herramientas de observación, planificación y aprendizaje. Accesos a mapa, trayectorias, planificación, Luna, estaciones y lecturas según acceso.

**Dónde.** Barra de navegación › Explorar

**Cómo usarlo.**

- Tocá la tarjeta en Índices o la pestaña en Pestañas.
- Para ver una herramienta disponible en otro nivel, revisá Ajustes › Nivel de uso.

**Controles.** Explorar

**Preguntas.** ¿Dónde está el Mapa del cielo? · ¿Dónde encuentro las herramientas de fotografía?

**También se busca como.** herramientas · exploración · índice

**Disponibilidad.** Todos los niveles. Sin permiso para abrir el menú. Requisitos por destino. La lista efectiva depende del nivel, política y recursos del dispositivo.

**Claves de acceso.** —

**Clasificación de navegación.** Directa existente. `explore.index`.

**Navegación actual.** EXPLORE:index en Índices; selección de sección en Pestañas.

**Acciones del contrato.** `explore.index`. Abrir la modalidad guardada y no prometer destinos que el teléfono filtre.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Navegación](#fuente-navigation)

### Mapa del cielo (`sky_map.open`)

Orientarse y reconocer el cielo para un lugar y momento. Estrellas, constelaciones, Sol, Luna, planetas y, según controles y datos, otros objetos y detalles.

**Dónde.** Explorar › Mapa del cielo. Algunas tarjetas ofrecen apertura contextual.

**Cómo usarlo.**

- Arrastrá para recorrer el cielo y pellizcá para cambiar el zoom.
- Elegí la proyección y modificá manualmente fecha/hora o tocá Ahora.
- En Opciones del mapa consultá Referencias, Localizar o Visualización. Tocá un objeto para ver su ficha.

**Controles.** Opciones del mapa · Referencias · Localizar · Visualización · Ahora

**Preguntas.** ¿Cómo encuentro el sur o la Cruz del Sur? · ¿Cómo cambio la hora del mapa?

**También se busca como.** planisferio · carta estelar · mapa estelar · buscar un astro · cielo circular

**Disponibilidad.** Desde Básico por defecto. Lugar guardado y recursos del visor. Estrellas/posiciones básicas funcionan sin red. En entradas normales propone vista direccional y una hora local de crepúsculo cuando corresponde; al entrar desde un evento conserva el instante. Las capas avanzadas están condicionadas por nivel.

**Claves de acceso.** `screen.sky-map`

**Clasificación de navegación.** Contextual. `sky_map.open`.

**Navegación actual.** EXPLORE:sky-map recibe instante, objetivo solar/lunar/planetario o sección del panel. Mantiene las reglas del visor.

**Acciones del contrato.** `sky_map.open`. Otros objetivos del índice, como estrellas, cometas o estaciones, se buscan manualmente.

**Operaciones candidatas.** `objects.position` · `objects.constellation`

**Evidencia.** [Mapa del cielo](#fuente-map)

### Referencias (`sky_map.open.references`)

Mostrar guías para leer el mapa. Figuras y nombres de constelaciones; Completo puede tener además otras referencias.

**Dónde.** Explorar › Mapa del cielo › Opciones del mapa › Referencias

**Cómo usarlo.**

- Activá o desactivá las referencias desde el panel. Las figuras y nombres se controlan por separado.

**Controles.** Referencias

**Preguntas.** ¿Cómo activo las líneas de las constelaciones? · ¿Dónde están las referencias avanzadas?

**También se busca como.** líneas · grilla · constelaciones · etiquetas

**Disponibilidad.** Desde Básico por defecto. Recursos locales del mapa. Figuras y nombres están disponibles desde Básico. Las demás referencias de map.advanced-layers requieren Completo por defecto y pueden ocultarse por política.

**Claves de acceso.** `screen.sky-map` · `map.advanced-layers` (Completo)

**Clasificación de navegación.** Directa con adaptación. `sky_map.open {"section":"references"}`.

**Navegación actual.** EXPLORE:sky-map abre Opciones del mapa en la sección indicada mediante references.

**Acciones del contrato.** `sky_map.open`. El nivel y la política habilitan la sección; abrir no activa capas, reproducción ni preferencias.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Mapa del cielo](#fuente-map)

### Localizar (`sky_map.open.locate`)

Encontrar un objeto y centrar la vista. Resultados del catálogo disponible y ficha del objetivo, con estado respecto del horizonte cuando corresponde.

**Dónde.** Explorar › Mapa del cielo › Opciones del mapa › Localizar

**Cómo usarlo.**

- Buscá el astro y tocá Localizar en el resultado. Podés leer su ficha aunque el objeto resulte tenue o quede bajo el horizonte.
- Si tus opciones lo permiten, cambiá magnitud límite o suelo en Visualización para ver más objetos.

**Controles.** Localizar · Visualización · Realista · Negro

**Preguntas.** ¿Cómo busco Saturno en el mapa? · ¿Por qué encuentro una estrella pero no la veo dibujada?

**También se busca como.** buscar estrella · centrar astro · magnitud límite · mostrar debajo del horizonte

**Disponibilidad.** Desde Básico por defecto. Catálogo instalado; estaciones y cometas requieren sus propios datos y acceso. Básico y Fotografía usan magnitud límite 4, suelo visible y Vía Láctea al 70 % en Realista. Editar esos valores depende de map.magnitude, map.ground y map.milky-way-controls, Completo por defecto.

**Claves de acceso.** `screen.sky-map` · `map.magnitude` (Completo) · `map.ground` (Completo) · `map.milky-way-controls` (Completo) · `map.stations` (Completo) · `map.comets` (Completo)

**Clasificación de navegación.** Directa con adaptación. `sky_map.open {"section":"locate"}`.

**Navegación actual.** EXPLORE:sky-map abre Opciones del mapa en la sección indicada mediante locate.

**Acciones del contrato.** `sky_map.open`. El nivel y la política habilitan la sección; abrir no activa capas, reproducción ni preferencias.

**Operaciones candidatas.** `objects.position`

**Evidencia.** [Mapa del cielo](#fuente-map)

### Visualización (`sky_map.open.visualization`)

Ajustar la apariencia del mapa y, cuando corresponde, qué se dibuja. Fondos y controles de magnitud, suelo o Vía Láctea según las capacidades habilitadas.

**Dónde.** Explorar › Mapa del cielo › Opciones del mapa › Visualización

**Cómo usarlo.**

- Elegí Realista o Negro. Si se muestran controles avanzados, ajustá magnitud límite, suelo o Vía Láctea por separado.

**Controles.** Visualización · Realista · Negro

**Preguntas.** ¿Cómo pongo fondo negro? · ¿Cómo muestro estrellas más débiles?

**También se busca como.** fondo del mapa · brillo · estrellas tenues · Vía Láctea · suelo

**Disponibilidad.** Desde Básico por defecto. Recursos locales del mapa. Si los controles avanzados no están permitidos, sus valores efectivos se limitan sin borrar las preferencias guardadas. Magnitud, suelo y Vía Láctea requieren Completo por defecto.

**Claves de acceso.** `screen.sky-map` · `map.magnitude` (Completo) · `map.ground` (Completo) · `map.milky-way-controls` (Completo)

**Clasificación de navegación.** Directa con adaptación. `sky_map.open {"section":"visualization"}`.

**Navegación actual.** EXPLORE:sky-map abre Opciones del mapa en la sección indicada mediante visualization.

**Acciones del contrato.** `sky_map.open`. El nivel y la política habilitan la sección; abrir no activa capas, reproducción ni preferencias.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Mapa del cielo](#fuente-map)

### Tiempo (`map.playback`)

Ver cómo cambia el cielo al pasar el tiempo. Animación y velocidad del reloj del mapa.

**Dónde.** Explorar › Mapa del cielo › Opciones del mapa › Tiempo

**Cómo usarlo.**

- Abrí Tiempo y elegí reproducción y velocidad cuando se ofrezcan. Detené la reproducción o volvé a Ahora para regresar a la hora real.

**Controles.** Tiempo · Ahora

**Preguntas.** ¿Cómo acelero el tiempo en el mapa? · ¿Puedo mover la hora a mano con Básico?

**También se busca como.** reproducir · animar cielo · acelerar · velocidad

**Disponibilidad.** Desde Completo por defecto. Lugar y recursos del mapa; cálculo local. Sin esa capacidad se mantiene edición manual y Ahora. La reproducción pertenece al mapa.

**Claves de acceso.** `map.playback`

**Clasificación de navegación.** Directa con adaptación. `sky_map.open {"section":"time"}`.

**Navegación actual.** EXPLORE:sky-map abre Opciones del mapa en la sección indicada mediante time.

**Acciones del contrato.** `sky_map.open`. El nivel y la política habilitan la sección; abrir no activa capas, reproducción ni preferencias.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Mapa del cielo](#fuente-map)

### Trayectorias (`map.planet-trails`)

Dibujar el desplazamiento aparente de planetas en el mapa estelar. Trazos del planeta seleccionado para el período del panel.

**Dónde.** Explorar › Mapa del cielo › Opciones del mapa › Trayectorias

**Cómo usarlo.**

- Abrí Trayectorias y elegí el planeta y la ventana en los controles disponibles.

**Controles.** Trayectorias

**Preguntas.** ¿Cómo dibujo el recorrido de un planeta entre las estrellas? · ¿Dónde se activan las trazas planetarias?

**También se busca como.** rastro planetario · trayectoria planetaria · órbita aparente

**Disponibilidad.** Desde Completo por defecto. Lugar guardado, efemérides planetarias locales. El recorrido es del mapa estelar y tiene su propia ventana. La pantalla independiente Trayectorias del Sol y la Luna muestra recorridos diarios de esos dos astros.

**Claves de acceso.** `map.planet-trails`

**Clasificación de navegación.** Directa con adaptación. `sky_map.open {"section":"trails"}`.

**Navegación actual.** EXPLORE:sky-map abre Opciones del mapa en la sección indicada mediante trails.

**Acciones del contrato.** `sky_map.open`. El nivel y la política habilitan la sección; abrir no activa capas, reproducción ni preferencias.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Mapa del cielo](#fuente-map)

### ISS y Tiangong (`map.stations`)

Encontrar estaciones espaciales en la vista del cielo. Posición en el mapa, búsqueda y ficha básica cuando hay datos orbitales vigentes.

**Dónde.** Explorar › Mapa del cielo › Opciones del mapa › Referencias o Localizar

**Cómo usarlo.**

- Habilitá la referencia de estaciones cuando esté disponible y buscá ISS o Tiangong.
- Para horarios de pasos, abrí la herramienta ISS y Tiangong de Explorar.

**Controles.** Referencias · Localizar

**Preguntas.** ¿Cómo encuentro la ISS en el mapa? · ¿Por qué no aparece Tiangong en la búsqueda?

**También se busca como.** EEI · estación china · estación en el mapa

**Disponibilidad.** Desde Completo por defecto. Datos orbitales recientes; se usan datos guardados si son válidos. Actualizar necesita internet. La posición del mapa corresponde al instante seleccionado y al lugar activo. Sin datos suficientes no se dibuja.

**Claves de acceso.** `map.stations`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Selección local por estación; la acción de mapa desde eventos admite contexto específico, no búsqueda genérica.

**Acciones del contrato.** `sky_map.open` · `stations.open`. Validar permiso de capa y datos antes de anunciar foco.

**Operaciones candidatas.** `station.state`

**Evidencia.** [Mapa del cielo](#fuente-map)

### Cometas (`map.comets`)

Localizar cometas del catálogo actualizado en el cielo. Posición aparente, datos disponibles del objeto y magnitud estimada cuando se conoce.

**Dónde.** Explorar › Mapa del cielo › Opciones del mapa › Referencias o Localizar

**Cómo usarlo.**

- Habilitá Cometas cuando aparezca y buscá por nombre. Usá Localizar para centrar el resultado.

**Controles.** Cometas · Referencias · Localizar

**Preguntas.** ¿Dónde busco un cometa? · ¿Por qué no aparece un cometa en otra fecha?

**También se busca como.** cometa · magnitud de un cometa · posición de cometa

**Disponibilidad.** Desde Completo por defecto. Catálogo descargado vigente y muestras suficientes para el instante. Actualizar requiere conexión. No hay posición fuera de la cobertura útil ni garantía de que sea visible a ojo. Fecha y política pueden ocultarlo.

**Claves de acceso.** `map.comets`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Selección local del catálogo de cometas del mapa.

**Acciones del contrato.** `sky_map.open`. Validar el ID de catálogo, revisión y cobertura antes de incorporar foco.

**Operaciones candidatas.** `comet.position_and_magnitude`

**Evidencia.** [Mapa del cielo](#fuente-map)

### Trayectorias del Sol y la Luna (`trajectories.open`)

Seguir recorridos diarios del Sol y la Luna sobre un mapa 3D. Arcos, posiciones y horarios respecto al horizonte del punto de trabajo.

**Dónde.** Explorar › Trayectorias del Sol y la Luna

**Cómo usarlo.**

- Elegí la fecha con calendario o flechas y mové el deslizador de hora. Usá Ahora para volver al instante real.
- En Opciones podés cambiar ubicación de trabajo, astro visible, foco y modo. Mové la cámara sin cambiar la fecha.

**Controles.** Opciones · Ahora · Sol · Luna · Simple · Didáctico

**Preguntas.** ¿Por dónde pasa la Luna sobre mi horizonte? · ¿Cómo veo el recorrido del Sol desde otro lugar?

**También se busca como.** arco solar · recorrido lunar · trayectorias 3D · mapa tridimensional

**Disponibilidad.** Todos los niveles. Lugar inicial confirmado y capacidades gráficas; cartografía puede necesitar datos de red. Cálculo local. Calendario 1900–2050. Mover el punto conserva instante y zona de referencia de la visita. El punto de trabajo no cambia el lugar activo.

**Claves de acceso.** `screen.trajectories`

**Clasificación de navegación.** Contextual. `trajectories.open`.

**Navegación actual.** EXPLORE:trajectories pasa la entrada existente de instante, observador, foco y zona de referencia.

**Acciones del contrato.** `trajectories.open`. El rango de pantalla es 1900–2050; se conserva el lugar activo.

**Operaciones candidatas.** `planning.trajectories`

**Evidencia.** [Trayectorias](#fuente-trajectories)

### Planificador (`planner.open`)

Planear desde qué punto y en qué dirección observar Sol o Luna. Azimuts dibujados en mapa, posición en el instante, salidas, puestas y próximas fases.

**Dónde.** Explorar › Planificador. También desde acontecimientos elegibles.

**Cómo usarlo.**

- Tocá el lugar de trabajo para elegir un punto. Ajustá fecha y hora, usá Ahora o seleccioná un acontecimiento del selector.
- Interpretá las líneas del mapa como direcciones desde el punto. Consultá las fichas de Sol y Luna.

**Controles.** Ahora · Sol · Luna

**Preguntas.** ¿Desde dónde vería salir la Luna? · ¿Cómo elijo otro lugar sin cambiar mi ubicación habitual?

**También se busca como.** planificador solar · dirección · azimut · rayos del mapa

**Disponibilidad.** Desde Fotografía por defecto. Lugar de trabajo válido y zona confirmada. El cálculo es local; las teselas y búsqueda de lugares pueden requerir internet. Los rayos no predicen obstáculos ni relieve. Cambiar el lugar de trabajo no altera el lugar activo.

**Claves de acceso.** `screen.planner`

**Clasificación de navegación.** Contextual. `planner.open`.

**Navegación actual.** EXPLORE:planner recibe instante y observador del contexto como lugar de trabajo.

**Acciones del contrato.** `planner.open`. No cambia el lugar guardado ni admite coordenadas enviadas por el modelo.

**Operaciones candidatas.** `planning.directions`

**Evidencia.** [Planificador](#fuente-planner)

### Fotografía (`photography.open`)

Preparar el encuadre de una escena celeste. Esquema de Luna y otros objetivos, campo de visión, horizonte y orientación de cámara para el equipo elegido.

**Dónde.** Explorar › Fotografía. También desde la cámara de una tarjeta elegible.

**Cómo usarlo.**

- Elegí fecha/hora u otro instante ofrecido. Seleccioná objetivos y ajustá sensor y distancia focal.
- Usá el esquema para revisar encuadre, giro y orientación; un gesto de arrastre ajusta el centro cuando está permitido.

**Controles.** Esquema · Ahora

**Preguntas.** ¿Entra la Luna y ese planeta en mi encuadre? · ¿Cómo pruebo otra distancia focal?

**También se busca como.** encuadre · cámara · lente · objetivo fotográfico · campo de visión

**Disponibilidad.** Desde Fotografía por defecto. Lugar guardado o contexto admitido. Catálogo y cálculos de escena locales. Es un esquema; un objeto puede estar bajo el horizonte o fuera del campo válido. Una entrada de tarjeta no cambia tus preferencias de equipo.

**Claves de acceso.** `screen.photography`

**Clasificación de navegación.** Contextual. `photography.open`.

**Navegación actual.** EXPLORE:photography admite UTC y objetivos planetarios/lunares tipados con el observador actual.

**Acciones del contrato.** `photography.open`. Conserva el equipo. Las escenas completas de acontecimientos siguen en la acción existente de sus tarjetas.

**Operaciones candidatas.** `photo.composition`

**Evidencia.** [Fotografía](#fuente-photo)

### La Luna de tu fecha favorita (`favorite_moon.open`)

Recrear la Luna de una fecha especial y preparar una imagen. Aspecto desde el lugar, fase, porcentaje iluminado y opciones de formato.

**Dónde.** Explorar › La Luna de tu fecha favorita.

**Cómo usarlo.**

- Elegí fecha y hora y consultá Así se veía.
- Elegí formato para celular o PC y si querés incluir texto. Tocá Descargar para elegir dónde guardar el PNG o Compartir para abrir el selector de Android.

**Controles.** Así se veía · Descargar · Compartir

**Preguntas.** ¿Cómo era la Luna cuando nací? · ¿Cómo descargo la imagen de esa Luna?

**También se busca como.** luna de cumpleaños · luna de nacimiento · luna de una fecha · imagen lunar

**Disponibilidad.** Desde Básico por defecto. Lugar confirmado; imagen calculada localmente. Compartir depende de apps disponibles. Zona del lugar; una hora que se repite puede requerir elección y una hora omitida debe corregirse. Descargar y compartir son gestos explícitos.

**Claves de acceso.** `screen.favorite`

**Clasificación de navegación.** Contextual. `favorite_moon.open`.

**Navegación actual.** EXPLORE:favorite admite fecha/hora locales y offset explícito si la hora es ambigua.

**Acciones del contrato.** `favorite_moon.open`. La acción muestra la vista previa; exportar o compartir requiere interacción.

**Operaciones candidatas.** `moon.favorite_date`

**Evidencia.** [Fecha favorita](#fuente-favorite)

### Luna interactiva (`interactive_moon.open`)

Explorar la Luna como globo y consultar su atlas. Fase y orientación para el lugar y fecha, relieve, cráteres, regiones y sitios de misiones.

**Dónde.** Explorar › Luna interactiva. También desde una recomendación de cráter.

**Cómo usarlo.**

- Arrastrá y pellizcá para girar y ampliar. Tocá Desde la Tierra para recuperar la vista terrestre.
- Elegí fecha y hora o tocá Ahora. En Controles elegí iluminación, densidad y categorías. Usá el buscador o tocá un rasgo para ver su ficha.

**Controles.** Desde la Tierra · Ahora · Controles · Realista · Toda iluminada · Pocas etiquetas · Normal · Muchas etiquetas

**Preguntas.** ¿Cómo busco el lugar del alunizaje? · ¿Cómo vuelvo a ver la Luna como desde la Tierra?

**También se busca como.** atlas lunar · cara oculta · Mar de la Tranquilidad · cráteres · Apolo

**Disponibilidad.** Desde Básico por defecto. Recursos locales del atlas, observador para apariencia terrestre y capacidad gráfica del visor. Toda iluminada facilita la exploración sin representar la luz solar del momento. La cara visible depende de la cámara. El host puede ocultar la entrada si el visor no está disponible.

**Claves de acceso.** `screen.moon`

**Clasificación de navegación.** Contextual. `interactive_moon.open`.

**Navegación actual.** EXPLORE:moon admite instante, rasgo del atlas o ambos, con un token de entrada local.

**Acciones del contrato.** `interactive_moon.open`. Revalida atlas, observador y recursos. Cada rasgo usa un ID instalado.

**Operaciones candidatas.** `moon.appearance` · `moon.atlas_and_recommendations`

**Evidencia.** [Luna interactiva](#fuente-moon)

### ISS y Tiangong (`stations.open`)

Consultar pasos y oportunidades de observar las estaciones. Próximos pasos por estación, salida/máximo/puesta, dirección, altura, datos orbitales y ventanas de observación óptica.

**Dónde.** Explorar › ISS y Tiangong

**Cómo usarlo.**

- Elegí fecha de inicio y una ventana de 12, 24 o 48 h. Revisá Próximos pasos y expandí un resultado para ver el paso completo.
- Diferenciá estar sobre el horizonte de una oportunidad óptica favorable.

**Controles.** ISS · Tiangong · Ambas · Próximos pasos · Hoy · 12 h · 24 h · 48 h · Todos los pasos · Potencialmente visibles · Paso geométrico completo

**Preguntas.** ¿Cuándo pasa la Estación Espacial Internacional? · ¿En qué dirección tengo que mirar?

**También se busca como.** ISS · EEI · Tiangong · estación china · paso visible

**Disponibilidad.** Desde Completo por defecto. Lugar guardado y datos orbitales de CelesTrak; conexión para actualizar. Paso y luz se calculan localmente con los datos disponibles. Con datos antiguos puede haber cobertura parcial o ninguna. La predicción puede cambiar tras maniobras. Geométrica hasta ±72 h y óptica hasta ±24 h de la época orbital.

**Claves de acceso.** `screen.satellites`

**Clasificación de navegación.** Contextual. `stations.open`.

**Navegación actual.** EXPLORE:satellites admite estación, inicio y ventana de la consulta de pasos.

**Acciones del contrato.** `stations.open`. El foco de paso, los controles orbitales y los tránsitos específicos conservan su acceso manual. La consulta requiere datos orbitales vigentes.

**Operaciones candidatas.** `station.passes_and_optical` · `station.state`

**Evidencia.** [Estaciones](#fuente-stations)

### Controles (`stations.open.orbit`)

Explorar la Tierra y el recorrido de las estaciones en un globo. Posición, traza y apariencia de la Tierra a la hora del visor.

**Dónde.** Explorar › ISS y Tiangong › globo al comienzo de la pantalla

**Cómo usarlo.**

- Girá y ampliá la Tierra. Pausá o reanudá el reloj del visor y usá Ahora · simulación para volver a la hora real.
- Abrí Controles para cambiar perspectiva, velocidad o iluminación, mostrar trayectorias o restablecer la vista.

**Controles.** Pausar · Reanudar · Ahora · simulación · Controles · Desde la Luna · Libre · Luz real · Toda iluminada · Trayectorias · Restablecer vista

**Preguntas.** ¿Dónde está la ISS ahora sobre la Tierra? · ¿Mover el globo cambia mis próximos pasos?

**También se busca como.** órbita 3D · globo de la ISS · posición sobre la Tierra

**Disponibilidad.** Desde Completo por defecto. Datos orbitales válidos y soporte gráfico. Los recursos del globo son locales. El reloj del globo es independiente de la búsqueda de pasos. No extrapola posiciones cuando no hay datos orbitales útiles.

**Claves de acceso.** `screen.satellites`

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Subvista local de estaciones; sin ruta contextual propia del asistente.

**Acciones del contrato.** `stations.open`. Abrir el destino padre. Verificar un foco orbital sólo si luego se incorpora.

**Operaciones candidatas.** `station.state`

**Evidencia.** [Estaciones](#fuente-stations)

### Tránsitos lunares (`stations.open.transits`)

Consultar si una estación cruza el disco lunar desde el lugar elegido. Cruce o acercamiento, máximo, duración y contactos disponibles, con escena cuando corresponde.

**Dónde.** Explorar › ISS y Tiangong › Tránsitos lunares

**Cómo usarlo.**

- Usá la fecha y ventana del listado. Abrí una ficha para consultar Geometría lunar y los contactos, si se calcularon.
- La campana aparece sólo en tránsitos elegibles para abrir Notificaciones.

**Controles.** Tránsitos lunares · Geometría lunar · Contactos del centro de la estación

**Preguntas.** ¿Puede pasar la ISS delante de la Luna? · ¿Es lo mismo un acercamiento que un tránsito?

**También se busca como.** cruce delante de la Luna · silueta de la ISS · tránsito ISS

**Disponibilidad.** Desde Completo por defecto. Lugar preciso y datos orbitales muy recientes; podría necesitar una actualización con internet. Pantalla limitada a ±6 h de la época orbital. Una aproximación no confirma un cruce. Los avisos de tránsitos solares/lunares usan una política propia.

**Claves de acceso.** `screen.satellites`

**Clasificación de navegación.** No es destino. La búsqueda se inicia desde la pantalla de la estación.

**Navegación actual.** Tarjetas locales dentro de EXPLORE:satellites. Avisos pueden seleccionar estación y fecha de tránsito.

**Acciones del contrato.** `stations.open` · `settings.notifications`. Validar identidad orbital y contexto si se ofrece foco exacto.

**Operaciones candidatas.** `station.lunar_transits`

**Evidencia.** [Estaciones](#fuente-stations)

### Contenidos (`content.search`)

Encontrar lecturas de astronomía sin salir de la app. Listado de artículos, temas, buscador y estados de lectura.

**Dónde.** Explorar › Contenidos

**Cómo usarlo.**

- Escribí en Buscar contenidos y tocá un resultado. Usá Borrar para limpiar la consulta.
- Si venís desde un tema, podés quitar sólo el filtro temático. Si falta la copia, abrí Datos y actualizaciones.

**Controles.** Buscar contenidos · Borrar · Quitar filtro temático · Datos y actualizaciones

**Preguntas.** ¿Dónde leo sobre las fases? · ¿Cómo quito el filtro de Contenidos?

**También se busca como.** artículos · biblioteca · lecturas · buscar temas

**Disponibilidad.** Desde Básico por defecto. Copia editorial descargada; se puede usar offline. La actualización requiere conexión. El buscador local consulta su copia instalada; puede diferir del sitio. Borrar texto conserva un filtro temático activo.

**Claves de acceso.** `screen.content`

**Clasificación de navegación.** Contextual. `content.search`.

**Navegación actual.** EXPLORE:content abre el listado y puede precargar una búsqueda acotada.

**Acciones del contrato.** `content.search` · `settings.updates`. Usa la copia editorial instalada; no promete resultados si falta la copia.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Contenidos y Trivias](#fuente-editorial)

### Título del artículo (`content.open`)

Leer un artículo y seguir lecturas relacionadas. Cuerpo editorial, imágenes, referencias y artículos relacionados cuando están publicados.

**Dónde.** Explorar › Contenidos › título del artículo, o enlace desde Inicio/Trivias.

**Cómo usarlo.**

- Tocá el artículo y desplazate por la lectura.
- Podés abrir una lectura relacionada y usar Atrás para regresar a la lista, con su posición y filtros.

**Controles.** Artículo no disponible · Datos y actualizaciones

**Preguntas.** ¿Puedo leer un artículo sin internet? · ¿Por qué no abre una lectura que vi antes?

**También se busca como.** leer artículo · lecturas relacionadas · artículo descargado

**Disponibilidad.** Desde Básico por defecto. Cuerpo en la copia local; algunas imágenes y elementos integrados necesitan internet. Una copia antigua no acredita una retirada. Si falta un artículo, actualizar el catálogo cuando haya conexión puede recuperarlo.

**Claves de acceso.** `screen.content`

**Clasificación de navegación.** Contextual. `content.open`.

**Navegación actual.** EXPLORE:content abre por ID editorial, resuelto al slug de la copia válida.

**Acciones del contrato.** `content.open`. La referencia ausente conserva el texto sin enlace; la acción no fuerza una descarga.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Contenidos y Trivias](#fuente-editorial)

### Leer sobre este fenómeno (`content.topic`)

Encontrar lecturas sobre un acontecimiento desde su ficha. Listado temático de artículos relacionados con la familia del evento.

**Dónde.** Tarjeta astronómica › icono de libro Leer sobre este fenómeno

**Cómo usarlo.**

- Tocá el libro si aparece, elegí un artículo y usá Atrás para regresar.
- Quitá el filtro temático si querés explorar todo Contenidos.

**Controles.** Leer sobre este fenómeno · Quitar filtro temático

**Preguntas.** ¿Qué significa libración? ¿Dónde lo leo? · ¿Qué hace el icono de libro?

**También se busca como.** lectura temática · aprender sobre un evento · libro

**Disponibilidad.** Desde Básico por defecto. Copia editorial v2 con tema y artículos disponibles; se respeta acceso a Contenidos. El libro depende de que el tema tenga lecturas locales y de la elegibilidad de la tarjeta.

**Claves de acceso.** `screen.content`

**Clasificación de navegación.** Contextual. `content.topic`.

**Navegación actual.** EXPLORE:content por ID de tema y token aplicado una vez.

**Acciones del contrato.** `content.topic`. Verificar tema y producto AL contra el snapshot; no inferir ID de un título.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Contenidos y Trivias](#fuente-editorial)

### Trivias (`trivias.open`)

Jugar una partida de seis preguntas sobre el cielo. Pregunta con opciones, corrección explicada, resultado y estadísticas de respuestas por pregunta.

**Dónde.** Explorar › Trivias

**Cómo usarlo.**

- Elegí una opción y leé la respuesta. Tocá Siguiente pregunta o Ver resultado.
- Al terminar, Otra partida inicia una nueva. Si salís, podés continuar la partida guardada.

**Controles.** Siguiente pregunta · Ver resultado · Otra partida

**Preguntas.** ¿Cómo empiezo otra trivia? · ¿Se guarda mi partida si cierro la app?

**También se busca como.** quiz · juego · preguntas de astronomía · puntaje

**Disponibilidad.** Desde Básico por defecto. Copia editorial local con suficientes preguntas. No necesita red para corregir ni jugar con la copia. Cada partida tiene seis preguntas. En el historial cuenta la última respuesta por ID, incluso si se respondió desde Inicio.

**Claves de acceso.** `screen.trivias`

**Clasificación de navegación.** Directa existente. `trivias.open`.

**Navegación actual.** EXPLORE:trivias sin parámetros. Puede abrir un artículo relacionado por slug.

**Acciones del contrato.** `trivias.open` · `content.open`. Abrir el juego existente; no alterar partida ni enviar respuestas.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Contenidos y Trivias](#fuente-editorial)

## Ajustes y primer inicio

### Ajustes (`settings.open`)

Encontrar las preferencias y el mantenimiento de la aplicación. Controles para nivel, avisos, lugar, actualizaciones, apariencia, visibilidad, privacidad y comentarios si están habilitados.

**Dónde.** Barra de navegación › Ajustes, o tocar el lugar del encabezado

**Cómo usarlo.**

- Tocá el encabezado de la opción que querés desplegar. Volvé con Atrás si llegaste desde otra herramienta.

**Controles.** Nivel de uso · Notificaciones · Ubicación · Datos y actualizaciones · Apariencia · Visibilidad · Privacidad

**Preguntas.** ¿Dónde cambio la configuración? · ¿Qué opciones tiene Ajustes?

**También se busca como.** preferencias · configuración · opciones de la app

**Disponibilidad.** Todos los niveles. Los ajustes generales son locales; cada sección informa su permiso o necesidad de red. La apertura de Ajustes no cambia tus preferencias por sí sola. Comentarios depende de la configuración remota.

**Claves de acceso.** —

**Clasificación de navegación.** Directa existente. `settings.open`.

**Navegación actual.** SETTINGS: raíz. Datos y actualizaciones y Notificaciones admiten sus entradas existentes.

**Acciones del contrato.** `settings.open` · `settings.updates` · `settings.notifications`. Abrir raíz o un panel ya soportado según el caso.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Ajustes y ubicación](#fuente-settings)

### Comenzar (`settings.open.setup`)

Completar la configuración pendiente antes del uso normal. Ubicación, nivel y aviso de estadísticas, según lo que falte confirmar.

**Dónde.** Primer inicio, o al actualizar si falta una confirmación

**Cómo usarlo.**

- Usá Detectar mi ubicación o Elegir otra ubicación si el lugar está pendiente.
- Elegí un nivel, revisá el aviso de estadísticas si aparece y confirmá con Comenzar o la opción que corresponda.

**Controles.** Detectar mi ubicación · Elegir otra ubicación · Elegir zona horaria · Comenzar

**Preguntas.** ¿Cómo empiezo a usar la app? · ¿Por qué me pide confirmar el nivel tras actualizar?

**También se busca como.** primer inicio · configuración inicial · alta · permiso inicial

**Disponibilidad.** Todos los niveles. Ubicación automática requiere permiso. La zona se puede seleccionar manualmente. La elección de estadísticas no bloquea herramientas por sí misma. Sólo se muestran pasos pendientes. El Básico predeterminado no equivale a nivel confirmado. No se inventa una ubicación.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Flujo local previo a la navegación. Una solicitud pendiente de widget o aviso se procesa luego de confirmar.

**Acciones del contrato.** —. Explicar el flujo; no ofrecer una acción que confirme decisiones.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Configuración y nivel](#fuente-setup)

### Nivel de uso (`settings.usage`)

Elegir cuántas herramientas y detalles se muestran. Tres niveles, explicación y borrador de elección.

**Dónde.** Ajustes › Nivel de uso

**Cómo usarlo.**

- Elegí Básico, Fotografía o Completo y tocá Guardar. Volvé a la sección que querías consultar.

**Controles.** Básico · Fotografía · Completo · Guardar

**Preguntas.** ¿Por qué no veo Fotografía o ISS y Tiangong? · ¿Cómo cambio a Completo?

**También se busca como.** modo básico · modo avanzado · nivel de fotografía · desbloquear herramientas

**Disponibilidad.** Todos los niveles. Local, sin registro ni permiso. La lista efectiva usa la última política remota válida o los valores incluidos. Guardar aplica inmediatamente y restablece los filtros lunares predeterminados. La política remota se aplica al volver a entrar a una pantalla. Las categorías lunares siguen disponibles.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `settings.usage`.

**Navegación actual.** SETTINGS: despliega y desplaza a Nivel de uso.

**Acciones del contrato.** `settings.usage` · `settings.open`. La configuración se conserva hasta que la persona la cambie.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Configuración y nivel](#fuente-setup)

### Ubicación (`settings.location`)

Cambiar desde dónde se calculan los horarios y visibilidad. Lugar activo, coordenadas, zona horaria y última medición cuando existe.

**Dónde.** Ajustes › Ubicación, o tocar el lugar del encabezado y desplegar Ubicación

**Cómo usarlo.**

- Elegí Ubicación automática para medir o Ubicación manual y mapa para seleccionar un lugar guardado o ingresar otro.
- Comprobá En uso y la zona mostrada.

**Controles.** Ubicación automática · Ubicación manual y mapa · En uso

**Preguntas.** ¿Cómo cambio de ciudad? · ¿Por qué los horarios tienen otra zona horaria?

**También se busca como.** ciudad · observador · zona horaria · lugar activo

**Disponibilidad.** Todos los niveles. El lugar confirmado se conserva sin conexión; las ayudas de mapas, búsqueda o detección de zona pueden necesitarla. La zona acompaña al lugar. La zona del teléfono se ofrece sólo como elección explícita en adquisición automática.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `settings.location`.

**Navegación actual.** SETTINGS: despliega Ubicación y puede acercar a Ubicación automática o Ubicación manual y mapa.

**Acciones del contrato.** `settings.location` · `settings.open`. No se solicita GPS ni se cambian los lugares al abrir.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Ajustes y ubicación](#fuente-settings)

### Ubicación automática (`settings.location.automatic`)

Medir el lugar con el dispositivo y guardarlo. Coordenadas, altura, precisión disponible, zona y última medición guardada.

**Dónde.** Ajustes › Ubicación › Ubicación automática

**Cómo usarlo.**

- Tocá Obtener ubicación y concedé el permiso de ubicación si lo querés usar.
- Confirmá la zona o elegila manualmente si hace falta. Tocá Guardar ubicación automática.
- Podés ajustar nombre, altura o zona en Opciones avanzadas de ubicación automática.

**Controles.** Obtener ubicación · Cancelar búsqueda · Elegir zona horaria · Guardar ubicación automática · Opciones avanzadas de ubicación automática · Activar ubicación en Android · Permisos de la aplicación

**Preguntas.** ¿Cómo uso el GPS? · ¿Qué hago si encuentra coordenadas pero no la zona?

**También se busca como.** GPS · detectar mi lugar · geolocalización · permiso de ubicación

**Disponibilidad.** Todos los niveles. Ubicación de Android de primer plano y servicio de ubicación activo. La detección de zona nueva normalmente requiere red. Si la red o la medición fallan, elegí zona o pasá a ubicación manual. Se puede usar la medición guardada después sin red.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `settings.location {"section":"automatic"}`.

**Navegación actual.** SETTINGS: despliega Ubicación y desplaza al bloque correspondiente.

**Acciones del contrato.** `settings.location`. El cambio de modo, permisos y guardado requieren interacción explícita.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Ajustes y ubicación](#fuente-settings)

### Ubicación manual y mapa (`settings.location.manual`)

Guardar puntos de observación y alternar entre ellos. Lista de lugares y formulario con mapa, coordenadas, nombre, altura y zona.

**Dónde.** Ajustes › Ubicación › Ubicación manual y mapa

**Cómo usarlo.**

- Tocá Agregar lugar o Editar. Usá Seleccionar en mapa o ingresá latitud y longitud.
- Confirmá la zona y tocá Guardar ubicación. Tocá el nombre de un lugar guardado para usarlo.
- Si querés quitar un lugar, tocá Eliminar y confirmá.

**Controles.** Agregar lugar · Editar · Eliminar · Seleccionar en mapa · Elegir zona horaria · Guardar ubicación

**Preguntas.** ¿Cómo guardo dos lugares? · ¿Puedo ingresar las coordenadas sin GPS?

**También se busca como.** lugares guardados · coordenadas · mapa de ubicación · latitud · longitud

**Disponibilidad.** Todos los niveles. Sin permiso de GPS para ingresar coordenadas. Mapa, búsqueda y resolución automática de zona pueden requerir red; elegir la zona manualmente funciona offline. Cuando cambiás las coordenadas, confirmá la zona de ese punto. El lugar activo afecta cálculos y avisos. Los puntos de trabajo de algunas herramientas son independientes.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `settings.location {"section":"manual"}`.

**Navegación actual.** SETTINGS: despliega Ubicación y desplaza al bloque correspondiente.

**Acciones del contrato.** `settings.location`. El cambio de modo, permisos y guardado requieren interacción explícita.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Ajustes y ubicación](#fuente-settings)

### Apariencia (`settings.appearance`)

Cambiar tema y forma de navegar entre herramientas. Tema del sistema, claro u oscuro; organización de Eventos y Explorar.

**Dónde.** Ajustes › Apariencia

**Cómo usarlo.**

- Elegí Sistema, Claro u Oscuro. En Navegación de secciones elegí Índices o Pestañas.

**Controles.** Sistema · Claro · Oscuro · Navegación de secciones · Índices · Pestañas

**Preguntas.** ¿Cómo activo el modo oscuro? · ¿Cómo vuelvo a las pestañas?

**También se busca como.** tema nocturno · apariencia · menú por tarjetas · tabs

**Disponibilidad.** Todos los niveles. Preferencias locales, sin permiso. Los visores científicos conservan sus fondos propios. Algunos widgets respetan el tema al actualizar, otros tienen fondo fijo.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `settings.appearance`.

**Navegación actual.** SETTINGS: despliega y desplaza a Apariencia.

**Acciones del contrato.** `settings.appearance` · `settings.open`. La configuración se conserva hasta que la persona la cambie.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Ajustes y ubicación](#fuente-settings)

### Visibilidad (`settings.visibility`)

Elegir si las sugerencias incluyen objetos para instrumentos. Opciones de observación a ojo o con instrumentos; influye en ciertas listas de objetos y recomendaciones.

**Dónde.** Ajustes › Visibilidad

**Cómo usarlo.**

- Elegí Simple vista si observás a ojo, o Con instrumentos para incluir objetos pensados para binoculares o telescopio.

**Controles.** Simple vista · Con instrumentos

**Preguntas.** ¿Cómo incluyo objetos para telescopio? · ¿Por qué no me muestra Urano o Neptuno en una selección?

**También se busca como.** a ojo desnudo · binoculares · telescopio · objetos débiles

**Disponibilidad.** Todos los niveles. Preferencia local, sin permiso. Es independiente de Nivel de uso. Urano y Neptuno pueden aparecer cuando la pantalla y sus filtros los admiten. No garantiza observación.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `settings.visibility`.

**Navegación actual.** SETTINGS: despliega y desplaza a Visibilidad.

**Acciones del contrato.** `settings.visibility` · `settings.open`. La configuración se conserva hasta que la persona la cambie.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Ajustes y ubicación](#fuente-settings)

### Privacidad (`settings.privacy`)

Elegir si compartís estadísticas y diagnósticos. Dos interruptores independientes y enlace a la política.

**Dónde.** Ajustes › Privacidad

**Cómo usarlo.**

- Abrí Privacidad y revisá Estadísticas de uso y Diagnósticos y rendimiento. Cambiá únicamente las opciones que querés compartir.

**Controles.** Estadísticas de uso · Diagnósticos y rendimiento

**Preguntas.** ¿Cómo dejo de compartir estadísticas? · ¿Los diagnósticos se activan junto con las estadísticas?

**También se busca como.** telemetría · datos de uso · informes de fallos · privacidad

**Disponibilidad.** Todos los niveles. Preferencias locales. El envío, cuando está habilitado, depende de conectividad y de la configuración de la compilación. El aviso inicial puede presentar opciones distintas. Cambiar un interruptor no modifica el otro ni el acceso por nivel.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `settings.privacy`.

**Navegación actual.** SETTINGS: despliega y desplaza a Privacidad.

**Acciones del contrato.** `settings.privacy` · `settings.open`. La configuración se conserva hasta que la persona la cambie.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Privacidad](#fuente-privacy)

### Datos y actualizaciones (`settings.updates`)

Ver el estado de datos externos y pedir una actualización. Última actualización o estado de Meteorología, Contenidos e ISS y Tiangong.

**Dónde.** Ajustes › Datos y actualizaciones. También desde estados editoriales sin copia.

**Cómo usarlo.**

- Tocá el icono de actualizar junto a la fuente que querés renovar. Revisá la última actualización y cualquier espera indicada.

**Controles.** Actualizar Meteorología · Actualizar Contenidos · Actualizar ISS y Tiangong

**Preguntas.** ¿Cómo actualizo los artículos? · ¿Dónde renuevo los datos de la ISS?

**También se busca como.** descargar datos · sincronizar · actualizar TLE · actualizar pronóstico

**Disponibilidad.** Todos los niveles. Internet para descargar. Meteorología necesita un lugar; las otras fuentes tienen disponibilidad propia. Las fuentes son independientes, con cadencias y límites propios. Si falla una actualización puede conservarse la última copia válida.

**Claves de acceso.** —

**Clasificación de navegación.** Directa existente. `settings.updates`.

**Navegación actual.** SETTINGS: despliega y desplaza a Datos y actualizaciones.

**Acciones del contrato.** `settings.updates`. La descarga mantiene sus controles y permisos actuales.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Datos y actualizaciones](#fuente-updates)

### Notificaciones (`settings.notifications`)

Activar o desactivar recordatorios por fenómeno. Ocho categorías de avisos y estado de permisos, canales y alarmas del sistema.

**Dónde.** Ajustes › Notificaciones, o campana de una ficha elegible

**Cómo usarlo.**

- Activá el interruptor de la categoría que te interesa. Por ejemplo, para un aviso de salida elegí Salidas de la Luna.
- Si Android las bloquea, usá Solicitar permiso de notificaciones o Configurar notificaciones en Android. Revisá Permitir alarmas exactas si se ofrece.

**Controles.** Salidas de la Luna · Salidas de superluna llena · Conjunciones observables · Eclipses observables · ISS frente al Sol · ISS frente a la Luna · Tiangong frente al Sol · Tiangong frente a la Luna · Solicitar permiso de notificaciones · Configurar notificaciones en Android · Permitir alarmas exactas

**Preguntas.** ¿Cómo activo una notificación de salida lunar? · ¿Por qué no sonó mi aviso?

**También se busca como.** avisos · recordatorios · campana · suscripciones · alertas

**Disponibilidad.** Todos los niveles. Lugar guardado y datos del fenómeno. Android puede exigir permiso de notificaciones, canal activo y acceso a alarmas exactas según versión. Tránsitos requieren datos orbitales recientes. Salida lunar y de superluna 15 min antes, conjunción al atardecer anterior a la mejor ventana, eclipse 24 h antes del inicio visible local y tránsito 6 h antes si hay datos. Android puede retrasar o bloquear. La campana abre el panel sin activar. No hay avisos para pasos ordinarios de estaciones.

**Claves de acceso.** —

**Clasificación de navegación.** Contextual. `settings.notifications`.

**Navegación actual.** SETTINGS: despliega Notificaciones y puede desplazar a una categoría concreta.

**Acciones del contrato.** `settings.notifications`. La fila mantiene permisos, interruptor y controles. Abrir no pide permisos ni programa avisos.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Notificaciones](#fuente-notifications)

### Comentarios y sugerencias (`comments.open`)

Enviar comentarios y consultar respuestas en la app. Conversación de esta instalación, mensajes pendientes y respuestas sin leer.

**Dónde.** Ajustes › Comentarios y sugerencias, si aparece

**Cómo usarlo.**

- Abrí la conversación, escribí y tocá Enviar. Podés usar un apodo opcional.
- Si marcás Adjuntar información técnica, revisá y confirmá qué se adjunta. Entrá de nuevo para leer respuestas o reintentar un pendiente.

**Controles.** Enviar · Adjuntar información técnica · Adjuntar datos · Reintentar envío · Reintentar actualización

**Preguntas.** ¿Cómo reporto un error? · ¿Dónde veo si me respondieron?

**También se busca como.** soporte · feedback · sugerencia · mensajes · contacto

**Disponibilidad.** Todos los niveles. Conexión para sincronizar y enviar; historial local si existe. Avisos de respuesta dependen del permiso y del servicio de entrega. Controlado por comments.enabled y disponibilidad del servicio. Puede haber un mensaje pendiente sin entregar. La identidad corresponde a esta instalación.

**Claves de acceso.** `comments.enabled`

**Clasificación de navegación.** Directa existente. `comments.open`.

**Navegación actual.** SETTINGS:comments, también desde aviso de respuesta con su entrada local.

**Acciones del contrato.** `comments.open`. Revalidar habilitación al pulsar. No crear conversación, adjuntar ni enviar por el usuario.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Comentarios](#fuente-comments)

## Sobre y Wear OS

### Sobre (`about.open`)

Conocer la aplicación, su versión y páginas informativas. Portada, versión, explicaciones, fuentes, condiciones y acceso al reloj cuando corresponde.

**Dónde.** Barra de navegación › Sobre

**Cómo usarlo.**

- Tocá la tarjeta de la lectura que buscás. El número de versión se muestra en la portada. Usá Atrás para volver a ella.

**Controles.** Qué ofrece Aquellas Lunas · Acerca del sitio · Fuentes y créditos · Términos y condiciones (más o menos)

**Preguntas.** ¿Dónde veo la versión? · ¿Dónde hay ayuda para conocer las herramientas?

**También se busca como.** acerca de · versión instalada · manual · ayuda

**Disponibilidad.** Todos los niveles. Textos incluidos. Enlaces externos pueden necesitar navegador y conexión. Carátula para reloj aparece sólo con evidencia compatible de Wear OS. Las páginas de Sobre no son la lista efectiva de accesos del dispositivo.

**Claves de acceso.** —

**Clasificación de navegación.** Directa existente. `about.open`.

**Navegación actual.** ABOUT: raíz con páginas internas por selección.

**Acciones del contrato.** `about.open`. Usar Sobre como destino padre y registrar subpáginas sólo si se añade entrada.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Sobre](#fuente-about)

### Qué ofrece Aquellas Lunas (`about.features`)

Leer una introducción a las herramientas disponibles. Descripción editorial de formas de observar, explorar y entender el cielo.

**Dónde.** Sobre › Qué ofrece Aquellas Lunas

**Cómo usarlo.**

- Tocá la tarjeta y recorré los apartados; para usar una herramienta, volvé a Eventos o Explorar.

**Controles.** Qué ofrece Aquellas Lunas

**Preguntas.** ¿Dónde hay una guía general de la app? · ¿Qué puedo hacer con Aquellas Lunas?

**También se busca como.** guía de funciones · empezar a explorar · manual

**Disponibilidad.** Todos los niveles. Lectura incluida y disponible offline. Es una página informativa; la lista de destinos efectiva depende del nivel y del dispositivo.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `about.features`.

**Navegación actual.** Sobre abre directamente Qué ofrece Aquellas Lunas.

**Acciones del contrato.** `about.features` · `about.open`. Atrás recupera el origen contextual; los enlaces externos exigen una pulsación propia.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Sobre](#fuente-about)

### Acerca del sitio (`about.site`)

Conocer el proyecto Aquellas Lunas y sus canales públicos. Historia y comunidad del proyecto, enlaces editoriales cuando están presentes.

**Dónde.** Sobre › Acerca del sitio

**Cómo usarlo.**

- Tocá la tarjeta y leé el documento. Abrí un enlace sólo si querés salir al destino indicado.

**Controles.** Acerca del sitio

**Preguntas.** ¿Quién hizo Aquellas Lunas? · ¿Dónde encuentro la comunidad del proyecto?

**También se busca como.** comunidad · historia · sitio web · autor

**Disponibilidad.** Todos los niveles. Lectura local; enlace externo puede requerir red. La app y el sitio tienen disponibilidades que pueden diferir.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `about.site`.

**Navegación actual.** Sobre abre directamente Acerca del sitio.

**Acciones del contrato.** `about.site` · `about.open`. Atrás recupera el origen contextual; los enlaces externos exigen una pulsación propia.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Sobre](#fuente-about)

### Fuentes y créditos (`about.credits`)

Consultar el origen de datos, recursos y herramientas. Atribuciones y enlaces a las fuentes científicas y técnicas incluidas.

**Dónde.** Sobre › Fuentes y créditos

**Cómo usarlo.**

- Abrí la tarjeta. Leé la fuente correspondiente y, si te interesa, tocá el enlace autorizado.

**Controles.** Fuentes y créditos

**Preguntas.** ¿De dónde salen los datos astronómicos? · ¿Dónde veo los créditos de las imágenes?

**También se busca como.** fuentes · autoría · atribución · licencias

**Disponibilidad.** Todos los niveles. Lectura local; enlaces externos pueden requerir red. Los créditos describen los recursos del proyecto; no muestran el proveedor efectivo de cada consulta.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `about.credits`.

**Navegación actual.** Sobre abre directamente Fuentes y créditos.

**Acciones del contrato.** `about.credits` · `about.open`. Atrás recupera el origen contextual; los enlaces externos exigen una pulsación propia.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Sobre](#fuente-about)

### Términos y condiciones (más o menos) (`about.terms`)

Consultar el texto informativo sobre el uso de la app. Condiciones y aclaraciones editoriales distribuidas con la aplicación.

**Dónde.** Sobre › Términos y condiciones (más o menos)

**Cómo usarlo.**

- Tocá el título y leé la página. Usá Atrás para regresar a Sobre.

**Controles.** Términos y condiciones (más o menos)

**Preguntas.** ¿Dónde leo las condiciones de uso? · ¿Dónde está el texto de Sobre?

**También se busca como.** términos · condiciones de uso · aviso legal

**Disponibilidad.** Todos los niveles. Documento incluido, sin permiso. Es un documento de lectura. Las preferencias de privacidad se administran en Ajustes.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `about.terms`.

**Navegación actual.** Sobre abre directamente Términos y condiciones (más o menos).

**Acciones del contrato.** `about.terms` · `about.open`. Atrás recupera el origen contextual; los enlaces externos exigen una pulsación propia.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Sobre](#fuente-about)

### Carátula para reloj (`about.watch_faces`)

Consultar un reloj Wear OS y sus opciones de carátula. Reloj elegido, versión de la app del reloj, carátula instalada/activa y última recepción de datos.

**Dónde.** Sobre › Carátula para reloj, cuando aparece

**Cómo usarlo.**

- Seleccioná el reloj si hay varios y tocá Consultar reloj. Si se ofrece Instalar o actualizar aplicación del reloj, completá ese flujo en el reloj o Play.
- Para una carátula, usá Instalar, Actualizar o Seleccionar y revisá la confirmación.

**Controles.** Consultar reloj · Aplicación del reloj · Instalar o actualizar aplicación del reloj · Carátula · Instalar · Actualizar · Seleccionar · Última recepción

**Preguntas.** ¿Por qué no me aparece Carátula para reloj? · ¿Cómo sé si el reloj recibió datos del teléfono?

**También se busca como.** Wear OS · watch face · esfera · reloj inteligente · sincronización

**Disponibilidad.** Todos los niveles. Nodo Wear OS conocido o conectado; operaciones requieren conexión con el reloj, soporte confirmado y puente instalado. Instalación de la app del reloj puede requerir Play. Wear OS 6 o superior para instalar la carátula por esta vía. Un reloj Bluetooth sencillo no basta. Un reloj conocido desconectado puede mostrar datos anteriores sin permitir cambios.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `about.watch_faces`.

**Navegación actual.** Sobre abre directamente Carátula para reloj.

**Acciones del contrato.** `about.watch_faces` · `about.open`. La detección y permisos del reloj conservan sus controles.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Wear OS](#fuente-wear)

### Carátula lunar (`about.watch_faces.lunar`)

Mostrar la Luna en un reloj compatible. Imagen lunar, iluminación y datos disponibles de fase/horarios que llegan del teléfono según el diseño.

**Dónde.** Sobre › Carátula para reloj › Carátula lunar

**Cómo usarlo.**

- Elegí Instalar o Seleccionar y confirmá si se ofrece. Para usarla, tocá Activar carátula o Continuar en el reloj cuando aparezca.
- Si ya se usó o no se concedió el permiso, mantené pulsada la carátula en el reloj y elegí Aquellas Lunas.

**Controles.** Carátula lunar · Activar carátula · Continuar en el reloj

**Preguntas.** ¿Cómo pongo la Luna en mi reloj? · ¿Por qué está instalada pero no activa?

**También se busca como.** esfera lunar · watchface lunar · Luna en Wear

**Disponibilidad.** Todos los niveles. Reloj compatible, puente actualizado, conexión y datos lunares del teléfono. Activación remota requiere permiso del reloj. Instalar un diseño puede reemplazar el diseño propio en el mismo espacio. Los datos pueden quedar pendientes o vencer sin nueva sincronización.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Sobre › Carátula para reloj o app Aquellas Lunas en Wear. Activación es gesto local.

**Acciones del contrato.** `about.watch_faces`. Ofrecer acceso a gestión si es elegible; no instalar ni activar por la persona.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Wear OS](#fuente-wear)

### Carátula día/noche (`about.watch_faces.daynight`)

Ver la hora y el ciclo de luz y Luna en Wear OS. Anillo de luz/oscuridad y datos astronómicos disponibles para el lugar del teléfono, con modo ambiente del diseño.

**Dónde.** Sobre › Carátula para reloj › Carátula día/noche

**Cómo usarlo.**

- Elegí el diseño y seguí Instalar, Actualizar o Seleccionar. Confirmá el reemplazo si se indica.
- Activá con el flujo ofrecido o elegí Aquellas Lunas desde el selector de carátulas del reloj.

**Controles.** Carátula día/noche · Instalar · Actualizar · Seleccionar

**Preguntas.** ¿Cómo pongo el anillo de día y noche en mi reloj? · ¿Por qué me pide actualizar la app del reloj?

**También se busca como.** esfera solar · reloj día noche · carátula con anillo

**Disponibilidad.** Todos los niveles. Reloj con soporte y versión del puente que incluya el diseño, conexión y datos sincronizados. La actualización automática al renovar el puente sólo se aplica al mismo diseño propio instalado si hay revisión compatible superior. No garantiza activación, descarga de Play ni datos nuevos.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Subselección de gestión Wear en Sobre, sin acción remota propia.

**Acciones del contrato.** `about.watch_faces`. Guiar hacia la fila del diseño. Instalación y selección requieren confirmación local.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Wear OS](#fuente-wear)

### Guía de la carátula (`about.watch_faces.guide`)

Leer la guía visual de los diseños desde el teléfono. Infografía incluida a pantalla completa con ayuda de lectura.

**Dónde.** Sobre › Carátula para reloj › Guía de la carátula

**Cómo usarlo.**

- Tocá Guía de la carátula. Pellizcá y arrastrá, o usá Ampliar, Alejar y Ajustar. Tocá Volver para regresar.

**Controles.** Guía de la carátula · Ampliar · Alejar · Ajustar · Volver

**Preguntas.** ¿Cómo se interpreta la carátula? · ¿Dónde está la guía rápida del reloj?

**También se busca como.** manual de Wear · infografía · guía rápida de la carátula

**Disponibilidad.** Todos los niveles. Imagen local; entrada condicionada por la disponibilidad del panel Wear y el estado que muestra los diseños. La guía sólo explica los diseños; abrirla no cambia el reloj.

**Claves de acceso.** —

**Clasificación de navegación.** Directa con adaptación. `about.watch_faces.guide`.

**Navegación actual.** Sobre abre el mismo visor local de Guía de la carátula cuando hay elegibilidad Wear.

**Acciones del contrato.** `about.watch_faces`. La prueba de la guía requiere esa elegibilidad; no cambia la carátula activa.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Wear OS](#fuente-wear)

### Datos lunares (`about.watch_faces.companion`)

Ver en el reloj si recibió datos y gestionar el estado local de la carátula. Iluminación, próxima fase, última recepción y estado de instalación o activación.

**Dónde.** Launcher del reloj Wear OS › Aquellas Lunas

**Cómo usarlo.**

- Abrí Aquellas Lunas en el reloj. Revisá Datos lunares y usá Actualizar estado para releer el estado. Si se muestra Activar carátula, seguí el flujo del reloj.

**Controles.** Datos lunares · Actualizar estado · Instalar carátula · Actualizar carátula · Activar carátula · Cerrar

**Preguntas.** ¿Dónde compruebo en el reloj cuándo recibió datos? · ¿Actualizar estado vuelve a calcular el cielo?

**También se busca como.** app del reloj · datos recibidos · estado de sincronización · complicaciones

**Disponibilidad.** Todos los niveles. App del reloj instalada. Los datos vigentes requieren recepción desde el teléfono. Las carátulas pueden usar proveedores de datos instalados en el reloj. Actualizar estado consulta el estado local. La última recepción no prueba que la carátula esté activa ni que siga vigente. Las posibilidades de elegir proveedores dependen de la carátula del reloj.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Actividad del reloj desde su launcher. Sobre muestra información del reloj elegido en el teléfono.

**Acciones del contrato.** `about.watch_faces`. Explicar el flujo en ambos dispositivos; no enviar comandos al reloj.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Wear OS](#fuente-wear)

### Aquellas Lunas · Luna (`about.watch_faces.complications`)

Usar datos de Aquellas Lunas como elementos de una carátula compatible en Wear OS. El reloj puede ofrecer elementos como Luna, Orientación, Salida del Sol, Puesta del Sol, Salida de la Luna, Puesta de la Luna, Próxima fase, Evento lunar y Día y noche. La lista depende del espacio y tipo que acepte la carátula.

**Dónde.** Editor de una carátula compatible en Wear OS › selector de elementos disponibles

**Cómo usarlo.**

- Si la carátula permite editar un espacio compatible, buscá los datos cuyo nombre comienza por Aquellas Lunas. Elegí el elemento ofrecido y verificá que haya datos recibidos del teléfono.

**Controles.** Aquellas Lunas · Luna · Aquellas Lunas · Orientación · Aquellas Lunas · Próxima fase · Aquellas Lunas · Día y noche

**Preguntas.** ¿Puedo poner sólo la Luna en una esfera compatible? · ¿Por qué no aparece un dato en ese espacio?

**También se busca como.** complicación · elemento de carátula · recuadro de datos

**Disponibilidad.** Todos los niveles. Componente Wear instalado, datos sincronizados y carátula que acepte el tipo de elemento. Los nombres están declarados por el puente; el selector y sus compatibilidades dependen del reloj. No se acredita compatibilidad con todas las esferas ni edición en todos los modelos.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Selector del sistema del reloj. No hay ruta propia desde el móvil para elegir el espacio.

**Acciones del contrato.** `about.watch_faces`. Explicar condición y consultar la gestión; no prometer que un espacio concreto es compatible.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Wear OS](#fuente-wear)

## Widgets de Android

### Luna actual (`help.widgets.moon`)

Mirar la Luna desde la pantalla de inicio del teléfono. Imagen lunar, fase e iluminación actualizadas de forma periódica.

**Dónde.** Pantalla de inicio de Android › Widgets › Aquellas Lunas › Luna actual

**Cómo usarlo.**

- Abrí el selector de widgets del launcher y agregá Luna actual. Tocá el widget para abrir la app.

**Controles.** Luna actual

**Preguntas.** ¿Cómo pongo la Luna en el escritorio del celular? · ¿Se actualiza en tiempo real?

**También se busca como.** widget lunar · escritorio · pantalla de inicio · mini Luna

**Disponibilidad.** Todos los niveles. Lugar guardado y launcher compatible con widgets. El cálculo usa datos locales. El fondo es oscuro. Entre actualizaciones se conserva la imagen calculada; periodo y tamaño dependen del sistema y no es un fondo de pantalla.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Abre la actividad principal de la app. El agregado se hace en el launcher.

**Acciones del contrato.** `help.widgets.moon`. Explicar cómo añadirlo; la ayuda no instala ni fija widgets.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Widget Luna actual](#fuente-widgetmoon)

### Calendario lunar mensual (`help.widgets.monthly_moon`)

Consultar las fases y eventos de un mes desde el launcher. Miniaturas diarias y marcas de acontecimientos según datos y elegibilidad local.

**Dónde.** Pantalla de inicio de Android › Widgets › Aquellas Lunas › Calendario lunar mensual

**Cómo usarlo.**

- Agregá el widget. Usá las flechas para cambiar mes o tocá el encabezado para seleccionar mes y año.
- Tocá un día o un evento para abrir Eventos lunares en esa fecha.

**Controles.** Calendario lunar mensual

**Preguntas.** ¿Cómo cambio el mes del widget? · ¿Por qué tocar un día me lleva a Eventos lunares?

**También se busca como.** almanaque mensual · widget del mes · miniaturas lunares

**Disponibilidad.** Todos los niveles. Lugar guardado, launcher compatible y datos de fases/acontecimientos. Algunas consultas históricas pueden requerir conexión. Las flechas sustituyen el gesto lateral; Android maneja el tamaño real. Los símbolos dependen de la cobertura y visibilidad aplicable.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** EVENTS:lunar con fecha; puede aportar ID de evento, instante y token.

**Acciones del contrato.** `help.widgets.monthly_moon` · `lunar_events.open`. Guiar al launcher o reusar el destino nativo de Eventos lunares; no ejecutar el gesto por el usuario.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Widget mensual](#fuente-widgetmonth)

### Calendario solar y lunar (`help.widgets.solar_lunar`)

Ver de un vistazo 30 días de luz y presencia lunar en el launcher. Lista desplazable de fechas, miniaturas de Luna, luz/noche y barras de visibilidad lunar.

**Dónde.** Pantalla de inicio de Android › Widgets › Aquellas Lunas › Calendario solar y lunar

**Cómo usarlo.**

- Agregá el widget y desplazate verticalmente para ver más filas. Compará las barras y los horarios de salida o puesta.

**Controles.** Calendario solar y lunar · Fecha / Luna

**Preguntas.** ¿Cómo veo los próximos 30 días sin abrir la app? · ¿Por qué tocar una fila no abre El cielo hoy?

**También se busca como.** widget de 30 días · calendario con barras · horarios de luz

**Disponibilidad.** Todos los niveles. Lugar confirmado y launcher que soporte el widget; cálculo local. La ventana empieza en hoy para el lugar guardado. No tiene selector de fecha ni apertura por fila en el launcher. El Calendario de la app sí permite Ver día.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Sin destino contextual desde las filas del widget.

**Acciones del contrato.** `help.widgets.solar_lunar` · `calendar.open`. Explicar la diferencia de interacción o dirigir al Calendario de la app.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Widget Calendario solar y lunar](#fuente-widgetcal)

### Día/noche y Luna (`help.widgets.day_night`)

Consultar el ciclo diario y la Luna en un reloj visual del launcher. Anillo de día/noche, progreso horario, Luna y cruces de referencia según el diseño.

**Dónde.** Pantalla de inicio de Android › Widgets › Aquellas Lunas › Día/noche y Luna

**Cómo usarlo.**

- Agregá el widget y, si el launcher lo permite, ajustá el espacio para leer el anillo. Tocá para abrir la app.

**Controles.** Día/noche y Luna

**Preguntas.** ¿Cómo pongo el reloj solar y lunar en mi pantalla? · ¿Por qué el indicador no cambia cada minuto?

**También se busca como.** anillo solar · reloj día noche · widget circular · reloj lunar

**Disponibilidad.** Todos los niveles. Lugar guardado y launcher con widgets; cálculo local. Se actualiza periódicamente y su tamaño depende del launcher. Es independiente de la carátula del reloj Wear OS.

**Claves de acceso.** —

**Clasificación de navegación.** No es destino. Sin enlace propio.

**Navegación actual.** Abre la actividad principal de la app.

**Acciones del contrato.** `help.widgets.day_night`. Ayuda para el launcher, sin instalación automática.

**Operaciones candidatas.** Sólo información o guía de uso.

**Evidencia.** [Widget Día/noche](#fuente-widgetday)

## Fuentes de la auditoría

<a id="fuente-home"></a>

- **Inicio.** [HomeScreen.kt](../../app/src/main/java/com/aquellaslunas/app/home/HomeScreen.kt) · [LunarSummaryCard.kt](../../app/src/main/java/com/aquellaslunas/app/home/LunarSummaryCard.kt) · [inicio-android.md](../../docs/inicio-android.md)

<a id="fuente-navigation"></a>

- **Navegación.** [LunasApp.kt](../../app/src/main/java/com/aquellaslunas/app/LunasApp.kt) · [SectionIndex.kt](../../app/src/main/java/com/aquellaslunas/app/navigation/SectionIndex.kt) · [UsagePolicy.kt](../../app/src/main/java/com/aquellaslunas/app/usage/UsagePolicy.kt) · [navegacion-android.md](../../docs/navegacion-android.md)

<a id="fuente-day"></a>

- **El cielo hoy.** [SkyScreen.kt](../../app/src/main/java/com/aquellaslunas/app/sky/SkyScreen.kt) · [TodayComponents.kt](../../app/src/main/java/com/aquellaslunas/app/sky/TodayComponents.kt) · [cielo-hoy-android.md](../../docs/cielo-hoy-android.md)

<a id="fuente-night"></a>

- **El cielo esta noche.** [NightScreen.kt](../../app/src/main/java/com/aquellaslunas/app/sky/NightScreen.kt) · [NightEditorial.kt](../../app/src/main/java/com/aquellaslunas/app/sky/NightEditorial.kt) · [cielo-noche-android.md](../../docs/cielo-noche-android.md)

<a id="fuente-calendar"></a>

- **Calendario.** [CalendarScreen.kt](../../app/src/main/java/com/aquellaslunas/app/calendar/CalendarScreen.kt) · [calendario-android.md](../../docs/calendario-android.md)

<a id="fuente-events"></a>

- **Eventos lunares.** [EventListComponents.kt](../../events-ui/src/main/java/com/aquellaslunas/app/events/EventListComponents.kt) · [LunarEventsData.kt](../../events-ui/src/main/java/com/aquellaslunas/app/events/LunarEventsData.kt) · [AndroidCalendar.kt](../../events-ui/src/main/java/com/aquellaslunas/app/calendar/export/AndroidCalendar.kt) · [contrato-tarjetas-acontecimientos.md](../../docs/contrato-tarjetas-acontecimientos.md) · [eventos-planes-abc.md](../../docs/eventos-planes-abc.md)

<a id="fuente-eclipse"></a>

- **Eclipses.** [EclipseContent.kt](../../feature-eclipses/src/main/java/com/aquellaslunas/app/eclipses/EclipseContent.kt) · [EclipseDiskView.kt](../../feature-eclipses/src/main/java/com/aquellaslunas/app/eclipses/EclipseDiskView.kt) · [EclipseMaps.kt](../../feature-eclipses/src/main/java/com/aquellaslunas/app/eclipses/EclipseMaps.kt) · [eclipses-android.md](../../docs/eclipses-android.md)

<a id="fuente-simulation"></a>

- **Simulación 3D.** [EclipseSimulationCardAction.kt](../../app/src/main/java/com/aquellaslunas/app/eclipses/EclipseSimulationCardAction.kt) · [index.html](../../app/src/main/assets/solar-view/index.html) · [simulaciones-solares-dinamicas-android.md](../../docs/simulaciones-solares-dinamicas-android.md) · [simulaciones-lunares-visibilidad-android.md](../../docs/simulaciones-lunares-visibilidad-android.md)

<a id="fuente-map"></a>

- **Mapa del cielo.** [StarMapContent.kt](../../feature-starmap/src/main/java/com/aquellaslunas/app/starmap/StarMapContent.kt) · [SkyMapOptionsPanel.kt](../../feature-starmap/src/main/java/com/aquellaslunas/app/starmap/SkyMapOptionsPanel.kt) · [UsagePolicy.kt](../../app/src/main/java/com/aquellaslunas/app/usage/UsagePolicy.kt) · [mapa-cielo-android.md](../../docs/mapa-cielo-android.md) · [niveles-uso.md](../../docs/niveles-uso.md) · [cometas-mapa-cielo.md](../../docs/cometas-mapa-cielo.md)

<a id="fuente-trajectories"></a>

- **Trayectorias.** [TrajectoryScreen.kt](../../photo-planning/src/main/java/com/aquellaslunas/planner3d/TrajectoryScreen.kt) · [TrajectoriesController.kt](../../photo-planning/src/main/java/com/aquellaslunas/planner3d/TrajectoriesController.kt) · [trayectorias-sol-luna.md](../../docs/trayectorias-sol-luna.md)

<a id="fuente-planner"></a>

- **Planificador.** [PlannerScreen.kt](../../photo-planning/src/main/java/com/aquellaslunas/app/planner/PlannerScreen.kt) · [planificador-android.md](../../docs/planificador-android.md)

<a id="fuente-photo"></a>

- **Fotografía.** [PhotographyScreen.kt](../../photo-planning/src/main/java/com/aquellaslunas/app/photography/PhotographyScreen.kt) · [fotografia-planificador-android.md](../../docs/fotografia-planificador-android.md)

<a id="fuente-favorite"></a>

- **Fecha favorita.** [FavoriteMoonScreen.kt](../../app/src/main/java/com/aquellaslunas/app/favorite/FavoriteMoonScreen.kt) · [luna-fecha-favorita-android.md](../../docs/luna-fecha-favorita-android.md)

<a id="fuente-moon"></a>

- **Luna interactiva.** [InteractiveMoonScreen.kt](../../feature-moon-interactive/src/main/java/com/aquellaslunas/app/moon/interactive/InteractiveMoonScreen.kt) · [LunarExplorationControls.kt](../../feature-moon-interactive/src/main/java/com/aquellaslunas/app/moon/interactive/LunarExplorationControls.kt) · [luna-interactiva-android.md](../../docs/luna-interactiva-android.md)

<a id="fuente-stations"></a>

- **Estaciones.** [SatelliteScreen.kt](../../app/src/main/java/com/aquellaslunas/app/satellites/SatelliteScreen.kt) · [OrbitalPanel.kt](../../app/src/main/java/com/aquellaslunas/app/satellites/globe/OrbitalPanel.kt) · [LunarTransitComponents.kt](../../app/src/main/java/com/aquellaslunas/app/satellites/LunarTransitComponents.kt) · [iss-tiangong-android.md](../../docs/iss-tiangong-android.md)

<a id="fuente-editorial"></a>

- **Contenidos y Trivias.** [ContentScreen.kt](../../app/src/main/java/com/aquellaslunas/app/content/ContentScreen.kt) · [ContentSnapshot.kt](../../app/src/main/java/com/aquellaslunas/app/content/ContentSnapshot.kt) · [EditorialPlayScreen.kt](../../app/src/main/java/com/aquellaslunas/app/content/EditorialPlayScreen.kt) · [EditorialContentCard.kt](../../app/src/main/java/com/aquellaslunas/app/design/EditorialContentCard.kt) · [contenido-listado-android.md](../../docs/contenido-listado-android.md) · [content-topics-android.md](../../docs/content-topics-android.md) · [trivias-android.md](../../docs/trivias-android.md)

<a id="fuente-settings"></a>

- **Ajustes y ubicación.** [ObserverScreen.kt](../../app/src/main/java/com/aquellaslunas/app/observer/ObserverScreen.kt) · [settings-places.md](../../docs/settings-places.md) · [optimizacion-zonas-horarias.md](../../docs/optimizacion-zonas-horarias.md)

<a id="fuente-setup"></a>

- **Configuración y nivel.** [UsageSettings.kt](../../app/src/main/java/com/aquellaslunas/app/usage/UsageSettings.kt) · [UsagePolicy.kt](../../app/src/main/java/com/aquellaslunas/app/usage/UsagePolicy.kt) · [niveles-uso.md](../../docs/niveles-uso.md)

<a id="fuente-privacy"></a>

- **Privacidad.** [ObserverScreen.kt](../../app/src/main/java/com/aquellaslunas/app/observer/ObserverScreen.kt) · [AnalyticsNotice.kt](../../app/src/main/java/com/aquellaslunas/app/privacy/AnalyticsNotice.kt) · [privacidad-estadisticas-android.md](../../docs/privacidad-estadisticas-android.md)

<a id="fuente-updates"></a>

- **Datos y actualizaciones.** [DataUpdatesSection.kt](../../app/src/main/java/com/aquellaslunas/app/observer/DataUpdatesSection.kt) · [settings-places.md](../../docs/settings-places.md)

<a id="fuente-weather"></a>

- **Meteorología.** [WeatherComponents.kt](../../app/src/main/java/com/aquellaslunas/app/weather/WeatherComponents.kt) · [meteorologia-android.md](../../docs/meteorologia-android.md)

<a id="fuente-notifications"></a>

- **Notificaciones.** [NotificationSettingsSection.kt](../../app/src/main/java/com/aquellaslunas/app/notifications/NotificationSettingsSection.kt) · [NotificationPlan.kt](../../app/src/main/java/com/aquellaslunas/app/notifications/NotificationPlan.kt) · [NotificationNavigation.kt](../../app/src/main/java/com/aquellaslunas/app/notifications/NotificationNavigation.kt) · [AndroidManifest.xml](../../app/src/main/AndroidManifest.xml) · [local-notifications.md](../../docs/local-notifications.md)

<a id="fuente-comments"></a>

- **Comentarios.** [CommentsScreen.kt](../../app/src/main/java/com/aquellaslunas/app/comments/CommentsScreen.kt) · [PublicContracts.kt](../../app/src/main/java/com/aquellaslunas/app/remote/PublicContracts.kt) · [comentarios-android.md](../../docs/comentarios-android.md)

<a id="fuente-about"></a>

- **Sobre.** [AboutScreen.kt](../../app/src/main/java/com/aquellaslunas/app/about/AboutScreen.kt) · [acerca-del-sitio.json](../../app/src/main/assets/about/acerca-del-sitio.json) · [sobre-android.md](../../docs/sobre-android.md)

<a id="fuente-wear"></a>

- **Wear OS.** [WatchFaceScreen.kt](../../app/src/main/java/com/aquellaslunas/app/wearpoc/WatchFaceScreen.kt) · [FacePreview.kt](../../app/src/main/java/com/aquellaslunas/app/wearpoc/FacePreview.kt) · [WatchFaceGuide.kt](../../app/src/main/java/com/aquellaslunas/app/wearpoc/WatchFaceGuide.kt) · [AndroidManifest.xml](../../wear-data-poc/src/main/AndroidManifest.xml) · [WatchFaceActivity.kt](../../wear-data-poc/src/main/java/com/aquellaslunas/wear/poc/WatchFaceActivity.kt) · [wear-os-gestion-reloj.md](../../docs/wear-os-gestion-reloj.md) · [wear-os-watch-face-push.md](../../docs/wear-os-watch-face-push.md) · [wear-os-guia-caratula.md](../../docs/wear-os-guia-caratula.md)

<a id="fuente-widgetmoon"></a>

- **Widget Luna actual.** [AndroidManifest.xml](../../app/src/main/AndroidManifest.xml) · [MoonWidget.kt](../../app/src/main/java/com/aquellaslunas/app/widget/MoonWidget.kt) · [widget-luna-android.md](../../docs/widget-luna-android.md)

<a id="fuente-widgetmonth"></a>

- **Widget mensual.** [AndroidManifest.xml](../../app/src/main/AndroidManifest.xml) · [MonthlyMoonViews.kt](../../app/src/main/java/com/aquellaslunas/app/widget/MonthlyMoonViews.kt) · [MonthlyMoonPicker.kt](../../app/src/main/java/com/aquellaslunas/app/widget/MonthlyMoonPicker.kt) · [widget-calendario-lunar-android.md](../../docs/widget-calendario-lunar-android.md)

<a id="fuente-widgetcal"></a>

- **Widget Calendario solar y lunar.** [AndroidManifest.xml](../../app/src/main/AndroidManifest.xml) · [SolarLunarWidgetViews.kt](../../app/src/main/java/com/aquellaslunas/app/widget/SolarLunarWidgetViews.kt) · [widget-calendario-solar-lunar-android.md](../../docs/widget-calendario-solar-lunar-android.md)

<a id="fuente-widgetday"></a>

- **Widget Día/noche.** [AndroidManifest.xml](../../app/src/main/AndroidManifest.xml) · [DayNightWidgetViews.kt](../../app/src/main/java/com/aquellaslunas/app/widget/DayNightWidgetViews.kt) · [widget-dia-noche-android.md](../../docs/widget-dia-noche-android.md)

<a id="fuente-notices"></a>

- **Avisos públicos.** [HomeScreen.kt](../../app/src/main/java/com/aquellaslunas/app/home/HomeScreen.kt) · [PublicContracts.kt](../../app/src/main/java/com/aquellaslunas/app/remote/PublicContracts.kt) · [servicios-publicos-android.md](../../docs/servicios-publicos-android.md)
