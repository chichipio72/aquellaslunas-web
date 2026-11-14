# Temas educativos de eventos

## Modelo y edición

`includes/content-topics.php` define el catálogo controlado de IDs y etiquetas y
las reglas comunes de eventos. Agregar temas en ese catálogo conserva todos los
IDs publicados. No se infieren asignaciones por títulos, slugs o palabras clave.
La tabla nueva `contenido_articulos_topics` guarda una relación múltiple con PK
`(articulo_id, topic_id)` e índice inverso. No cambia los IDs de artículos ni los
textos. La aplicación valida contra el catálogo en todas las escrituras.

Admin → Contenidos → Editar permite marcar/quitar temas; guarda las asignaciones
en la misma transacción que el artículo. Despublicar conserva las asignaciones,
pero elimina el artículo de la navegación temática y del exportador público.

El paquete de importación sigue siendo **version 1**, con el mismo esquema previo.
`articulo.topics` es opcional, por ejemplo:

```json
{"topics":["moon.phases","moon.horizon"]}
```

Es un fragmento del objeto `articulo`, no un paquete completo. Sólo admite un array
JSON de IDs exactos y únicos del catálogo: rechaza null, texto libre, objetos,
IDs desconocidos y duplicados. Omitirlo permite importar todos los paquetes
anteriores sin modificarlos; en artículos nuevos equivale a no asignar temas.
La importación de paquetes continúa siendo sólo de altas, sin sobrescrituras.
La exportación de paquetes incluye `topics`.

La revisión JSON masiva conserva también version 1 y acepta `topics` opcional en
cada entrada de `articulos`: ausente **conserva** las asignaciones; `[]` las quita;
una lista válida las reemplaza. La previsualización cuenta altas y bajas de temas.
El editor normal nunca usa texto libre para los temas.

## Selección editorial conservadora vigente

La revisión posterior solicitada por el editor reemplaza la siembra amplia de la
sección siguiente. Sólo conserva relaciones evidentes con la explicación del
evento; una mención secundaria no alcanza. Los límites editoriales son hasta
tres artículos por tema de evento y hasta dos temas por artículo. No es necesario
completar esos cupos y no se limita artificialmente la consulta pública para
ocultar asignaciones sobrantes.

| Tema | Artículos seleccionados (ID) | Motivo |
| --- | --- | --- |
| Fases lunares | 2 | Explica directamente el origen de las fases. |
| Superluna | 5 | Explica el fenómeno, su origen y su aspecto. |
| Perigeo y apogeo | 5, 48 | Define ambos extremos y desarrolla la geometría apsidal. |
| Nodos lunares | 42 | Explica los dos nodos y su movimiento. |
| Libraciones | 52 | Explica la libración en longitud, latitud y diurna. |
| Encuentros de la Luna | 40 | Explica expresamente conjunciones y desplazamiento relativo. |
| Luna fina y luz cenicienta | 38 | Explica el recorrido de la luz y cuándo observarla. |
| Luna al amanecer y al atardecer | 31 | Explica por qué la Luna llena sale al atardecer y se pone al amanecer. |
| Eclipses lunares | 1, 51 | Explica el eclipse lunar y por qué no ocurre cada mes. |
| Eclipses solares | 51, 55 | Explica la condición de eclipse y los tipos solares. |

Son **13 asignaciones en 11 artículos**, con un máximo real de dos artículos por
tema y dos temas por artículo. Se quitaron los vínculos de apoyo o incidentales de
los artículos 35, 36, 41, 53, 56, 64 y 66, y otros cruces secundarios. No se
reescribieron textos, palabras clave, relaciones entre artículos ni visibilidad.
El artículo 40 cubre encuentros explícitamente, aunque no todos sus subtipos;
no se presenta como una explicación especializada de cada planeta o cúmulo.

La revisión se aplica una sola vez mediante
`20261108_content_topics_conservative`. Conserva las asignaciones anteriores en
el plan de migración, comprueba IDs/slugs y la instantánea revisada, y aborta
atómicamente si hubo una edición concurrente. No vuelve a sembrarse durante
requests ni al editar desde Admin. No modificar la migración inicial aplicada.
Las pruebas de esta revisión usan SQLite aislado (`tests/content-topics-conservative.php`).

## Siembra inicial

La migración registrada `20261108_content_topics` crea la tabla y asigna estos
vínculos una sola vez. Cada inserción comprueba ID **y slug** del artículo revisado.
No ejecutar el cuerpo de la siembra de nuevo después de editar asignaciones.
La migración no cambia artículos, visibilidad ni palabras clave.

| ID temático | Etiqueta | IDs de artículos iniciales |
| --- | --- | --- |
| moon.phases | Fases lunares | 2, 31, 36, 53, 56, 64 |
| moon.supermoon | Superluna | 5, 64 |
| moon.apsis | Perigeo y apogeo | 5, 36, 48, 64 |
| moon.nodes | Nodos lunares | 36, 41, 42, 51 |
| moon.libration | Libraciones | 52, 66 |
| moon.encounter | Encuentros de la Luna | 40 |
| moon.earthshine | Luna fina y luz cenicienta | 38, 53, 56 |
| moon.horizon | La Luna al amanecer y al atardecer | 2, 31, 40, 56 |
| moon.eclipse.lunar | Eclipses lunares | 1, 41, 42, 51, 64 |
| moon.eclipse.solar | Eclipses solares | 35, 41, 42, 51, 55 |

Se revisaron títulos/resúmenes de todo el catálogo y el texto de los candidatos
adicionales. Los vínculos representan cobertura educativa, a veces parcial (en
particular encuentros, horizonte, ciclos y polos); no implican que cada artículo
explique todos los detalles de cada evento. Los artículos no se reescribieron.

## Exportación compatible y revisión consistente

- `GET /astro/content-export.php` o `?schema=1`: conserva la estructura v1, sin
  campos de temas. También conserva `schema_version: 1`. Los cambios exclusivos
  de asignaciones no invalidan su revisión.
- `GET /astro/content-export.php?schema=2`: opt-in para clientes nuevos,
  `schema_version: 2`. No se cambia silenciosamente el contrato predeterminado.
- Versiones distintas de 1/2 y parámetros schema de tipo array reciben 400.
- GET/HEAD, ETag, revalidación obligatoria y 304 continúan usando el mecanismo
  existente. Un fallo de lectura produce 503/no-store, nunca un catálogo parcial.

No se encontró código de los clientes Android publicados en este repositorio para
comprobar si sus parsers ignoran campos desconocidos. Por eso **no se agregan
campos a v1**: la compatibilidad no depende de esa tolerancia. Se verificó en una
base aislada que v1 conserva sus campos y no exporta temas.

El sobre v2 conserva `revision`, `complete: true`, `payload_sha256` y `payload`
(base64 del JSON UTF-8). El checksum se calcula sobre los bytes decodificados.
El payload conserva `base_url`, `articles`, `trivias`, `facts`, `counts` y todos sus
campos previos, y añade:

```json
{
  "topics": [{"id":"moon.libration","label":"Libraciones"}],
  "event_topic_rules": [{"type":"libration","topic":"moon.libration"}],
  "supermoon_rule": {
    "type":"moon_phase", "subtype":"full_moon",
    "field":"details.apparent_size_percent", "min_percent":95,
    "topic":"moon.supermoon", "priority":"before_event_topic_rules"
  },
  "articles": [{"id":52,"topics":["moon.libration"]}]
}
```

Ejemplo abreviado: los artículos reales conservan todos los campos anteriores y
las listas contienen todo el catálogo y todas las reglas. El umbral de superluna
es ilustrativo: el exportador usa el parámetro editorial vigente compartido con
la presentación web, no un umbral fijado por Android.

Las filas de artículos y sus asignaciones se leen en una transacción read-only
REPEATABLE READ. Catálogo, reglas y umbral se incorporan a la misma instantánea
exportada y al hash de revisión v2. Cambiar asignaciones, etiquetas, reglas,
publicación o datos asociados cambia esa revisión. No descargar temas y artículos
por separado. Si falta la migración, v2 responde 503; v1 y las páginas conservan
lectura transicional sin temas. Las escrituras de temas exigen la migración.

## Reglas para Android

Aplicar primero `supermoon_rule` cuando coincidan tipo, subtipo y dato numérico
finito mayor o igual al umbral. Si falta el dato, usar la regla de fase normal.
Después aplicar `event_topic_rules`: coincidencia exacta de `type` y, cuando la
regla lo declara, `subtype`. Un eclipse con subtipo desconocido no tiene fallback
al otro tipo. Ninguna regla depende del título del evento.

| Tipo público web | Subtipo requerido | Tema |
| --- | --- | --- |
| moon_phase | cualquiera | moon.phases |
| apsis | cualquiera | moon.apsis |
| lunar_nodes | cualquiera | moon.nodes |
| libration | cualquiera | moon.libration |
| conjunction | cualquiera | moon.encounter |
| earthshine | cualquiera | moon.earthshine |
| full_moon_observation, moonrise, moonset | cualquiera | moon.horizon |
| eclipse | lunar_eclipse | moon.eclipse.lunar |
| eclipse | solar_eclipse | moon.eclipse.solar |

El servicio histórico `/android/v1/events.php` usa `family` y `subtype`, no el
`type` público normalizado. Adaptar antes de aplicar las reglas:

| family histórica | type público | subtype público |
| --- | --- | --- |
| moon_phase | moon_phase | subtype original |
| lunar_apsis | apsis | subtype original |
| lunar_orbit | lunar_nodes | subtype original |
| lunar_libration | libration | subtype original |
| lunar_conjunction | conjunction | objeto de la conjunción |
| eclipse | eclipse | subtype original (solar_eclipse/lunar_eclipse) |

Para superlunas, normalizar `data` histórico a `details` y usar el porcentaje
cuando exista. Los derivados locales (luz cenicienta, oportunidades de horizonte)
se resuelven por sus tipos públicos. No se modifica la API histórica ni Android.

El cliente nuevo debe guardar en una única transacción local el catálogo completo
v2, su revisión, temas, asignaciones y reglas, después de comprobar versión,
complete, checksum, IDs y referencias. Reemplazar el conjunto público para retirar
artículos despublicados; ante un error conservar la última revisión válida.
Actualizar agregará artículos a temas sin cambios de código. Mostrar el libro
sólo si el tema resuelto tiene artículos en la revisión local. Mostrar etiquetas,
nunca IDs técnicos. Abrir Contenidos con el ID como estado del filtro y permitir
búsqueda textual adicional. Usar ETag por URL/version de esquema.

## Navegación web y despliegue

URL estable: `/astro/contenidos.php?topic=moon.libration`; admite `q` adicional.
Tema desconocido devuelve 404. Quitar filtro conserva la búsqueda y limpiar la
búsqueda conserva el tema. Listado → artículo → regreso/breadcrumb conserva ambos.
Las canonicals individuales de artículos permanecen por slug; los filtros usan
noindex/follow y canonical al catálogo general.

Libro SVG con nombre accesible, foco y dimensiones `context-action`, en Eventos,
Lo próximo e indicadores de horizonte/eclipses de Inicio, El cielo hoy, encuentros
de Esta noche y listado/detalle de eclipses. El renderer común de acciones integra
el libro; los lugares que componen acciones individuales usan el mismo helper.
La disponibilidad valida únicamente candidatos visibles con asignaciones y se
memoiza durante el request. No carga el catálogo editorial completo en Inicio.
Las acciones de Lo próximo pueden envolver en ancho reducido.

El despliegue incluye la migración en registry y en ambas listas de transferencia
de `scripts/desplegar.sh`. La migración se aplicó en el hosting mediante el cron común; la conexión local
a WEB_DB permaneció de sólo lectura. No habilitar escritura local contra la base
compartida: aplicar mediante el runner previsto en hosting.

## Validación

`tests/content-topics.php` usa exclusivamente SQLite en memoria y prueba edición,
persistencia múltiple, revisión heredada sin topics, rechazo de valores inválidos,
roundtrip JSON, v1/v2, checksum, revisiones, filtrado combinado, artículos ocultos,
inválidos y retirados, nuevas publicaciones y rollback ante un fallo de escritura.
`php -n tests/content-topics.php --pure` verifica el contrato JSON y las reglas con
PHP base. Ejecutar ambos dentro de `web-astro`, según AGENTS.md.
No ejecutar los tests antiguos de importación/editor que escriben en WEB_DB
compartida. Las regresiones puras de búsqueda, breadcrumb, relaciones y exportador
se ejecutan aparte. No se generaron capturas.

Verificación de presentación: el componente PHP real del libro y los estilos reales
se comprobaron en Chromium a 1440, 768, 390 y 320 px, con cinco acciones en la
cabecera de tarjeta, controles de búsqueda y selector de temas: sin desbordes,
con tamaño y foco visibles. Fue una prueba de componentes aislados, no una
prueba integral de páginas ni de Admin autenticado. No hubo capturas.

## Despliegue comprobado — 7 de noviembre de 2026

El hosting ya tenía los archivos web de temas, pero el cron se detenía antes de
alcanzar su migración: faltaba `scripts/migrations/create-web-push-local-slots.php`.
Se publicó por FTPS ese archivo necesario y la entrada CLI de
`create-content-topics.php`, con respaldo de la versión previa y comprobación de
bytes remotos. No se habilitaron escrituras locales ni se alteró `.env`.

El cron del hosting registró `20261108_content_topics` el 7 de noviembre a las
21:42 de Argentina (8 de noviembre 00:42 UTC) y terminó con estado success.
La tabla contiene 36 asignaciones para 18 artículos y los 10 temas previstos.
El checksum registrado coincide con el archivo publicado: esta migración ya
aplicada no debe reescribirse ni volver a sembrarse manualmente.

La ejecución directa desde la terminal del hosting también usa el lock y ledger
comunes, sin ejecutar envíos ni otras migraciones:

```sh
php /home/aquellaslunascom/public_html/astro/scripts/migrations/create-content-topics.php
```

Si ya figura aplicada, no vuelve a agregar las asignaciones que un editor haya
quitado. En local rechaza la conexión de sólo lectura antes de escribir.

Verificación HTTPS posterior: v2 responde 200 con checksum válido, 29 artículos
publicados y 36 asignaciones; If-None-Match devuelve 304. V1 conserva su esquema
sin campos temáticos y los mismos IDs. Los filtros de libraciones, eclipses
solares y fases devolvieron 2, 5 y 6 artículos respectivamente. Pasaron búsqueda
combinada, tema inválido/404, navegación de artículo y canonical por slug. Inicio
y Eventos devolvieron 200 con 8 y 35 enlaces educativos accesibles. No se realizó
un guardado administrativo sobre artículos reales durante estas comprobaciones.

La selección conservadora fue aplicada y registrada por el cron del hosting el
7 de noviembre de 2026 a las 21:54 de Argentina. La verificación de sólo lectura
confirmó 13 asignaciones en 11 artículos y un checksum de migración coincidente.
La exportación pública v2 contiene exactamente la selección revisada y cumple los
límites 3/2; la comparación del payload v1 antes/después confirmó que el resto del
contenido editorial público no cambió.
