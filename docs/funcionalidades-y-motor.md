# Funcionalidades públicas y motor astronómico

## Páginas y estado

Los estados describen el árbol de desarrollo actual, no certifican producción.
La visibilidad final del menú se persiste en `WEB_DB`; el sitemap es evidencia de
indexabilidad, no de presencia en menú.

| Sección | Ruta | Función y origen | Estado |
|---|---|---|---|
| Inicio | `/astro/` | resumen diario, “Esta noche”, próximos eventos, Luna Three.js y contexto satelital; fachadas PHP/API y eventos | ESTABLE |
| El cielo hoy | `/astro/cielo-de-hoy.php` | Sol, Luna, luz y condiciones del día; motor/fachadas y Open-Meteo opcional | FUNCIONAL / EN EVOLUCIÓN |
| El cielo esta noche | `/astro/cielo-de-esta-noche.php` | ventanas observables, encuentros y escena angular compartida | FUNCIONAL / EN EVOLUCIÓN |
| Calendario solar y lunar | `/astro/sol-y-luna.php` | días, salidas, puestas, tránsitos, fase y visibilidad | ESTABLE |
| Eventos lunares | `/astro/eventos.php` | eventos por rango/tipo, detalle, clima opcional y calendario | ESTABLE |
| Eclipses | `/astro/eclipses.php` | eclipses globales/locales, mapas y widgets | FUNCIONAL / EN EVOLUCIÓN |
| Planificador | `/astro/planificador.php` | direcciones Sol/Luna sobre mapa para instante y lugar | ESTABLE |
| Fotografía | `/astro/fotografia.php` | simulación de encuadre, sensor, focal 1–3000 mm, orientación, horizonte, arrastre y roll ±45° | FUNCIONAL / EN EVOLUCIÓN |
| Luna de fecha favorita | `/astro/luna-fecha-favorita.php` | Luna Three.js y wallpaper compartible por fecha/hora/lugar | FUNCIONAL / EN EVOLUCIÓN |
| Luna interactiva | `/astro/luna-interactiva.php` | globo 3D, capas, búsqueda, fichas y alunizajes | FUNCIONAL / EN EVOLUCIÓN |
| ISS y Tiangong | `/astro/iss-y-tiangong.php` | visualización orbital 3D y estado temporal | FUNCIONAL / EN EVOLUCIÓN |
| Explorador astronómico | `/astro/explorador/` | series/rangos, filtros, extremos y respuesta NDJSON progresiva | FUNCIONAL / EN EVOLUCIÓN |
| Contenidos | `/astro/contenidos.php` | índice/buscador MySQL; búsqueda `noindex` | ESTABLE |
| Artículo | `/astro/contenido.php?slug=…` | Markdown seguro, relaciones, trivias y embeds controlados | ESTABLE |
| Notificaciones | `/astro/notificaciones.php` | suscripción Push y preferencias del dispositivo | FUNCIONAL / EN EVOLUCIÓN |
| Ubicación | `/astro/ubicacion.php` | geolocalización/manual, mapa y persistencia central | ESTABLE |
| Canciones a la Luna | `/astro/canciones-a-la-luna.php` | contenido temático | ESTABLE |
| Qué ofrece | `/astro/que-podes-hacer.php` | presentación editorial desde JSON validado | ESTABLE |
| Fuentes y créditos | `/astro/fuentes-y-creditos.php` | fuentes desde JSON validado | ESTABLE |
| Acerca del sitio | `/astro/acerca-del-sitio.php` | identidad y propósito | ESTABLE |
| Galería/tienda | `/astro/galeria.php` | catálogo/checkout; fuera de indexación | FUNCIONAL / EN EVOLUCIÓN |
| Pruebas visuales | `/astro/pruebas-visuales.php` | laboratorio protegido por sesión debug | INTERNO |
| Endpoints JSON/ICS | `altitude-profile.php`, `astronomy-directions.php`, `astronomy-featured-dates.php`, `calendar-event.php` | proxies/descargas del mismo origen | INTERNO |
| Infografía de evento | `/astro/infografia-evento.php` | composición compartible, `noindex` | FUNCIONAL / EN EVOLUCIÓN |
| Embeds | `/astro/embeds/*` y `/astro/explorador/embed.php` | widgets sin navegación, `noindex` | FUNCIONAL / EN EVOLUCIÓN |
| Administración | `/astro/admin/` | contenidos, configuración, fuentes, Push, Luna, fotografía y widgets | INTERNO |

`acerca.php` es compatibilidad histórica; las URLs técnicas y administrativas no
son superficies de navegación pública. El sitemap enumera sólo las páginas que
el proyecto pretende indexar y agrega artículos visibles desde MySQL.

## Motor PHP portable

El código vive en `astronomy-engine/src` bajo `AstronomyEngine\` y se carga con
el autoloader manual de `includes/api-client.php`. El núcleo no requiere Python,
HTTP, base de datos ni dependencias Composer. PHP declarado: `>=8.5`; GD sólo es
necesario para el renderer PNG específico, no para los cálculos.

Capacidades comprobadas por clases y fachadas:

- Sol: posición ecuatorial/topocéntrica, distancia, radio aparente, ecuación del
  tiempo, altitud/acimut, salida, puesta, tránsito, períodos de luz y
  crepúsculos, días/rangos, solsticios y perfiles.
- Luna: posición, distancia, diámetro aparente, iluminación, elongación, edad y
  fase, altitud/acimut, salida/puesta/tránsito, intervalos visibles, orientación,
  ángulo del limbo, libración y apariencia del disco.
- Tamaño lunar comparativo: diámetro angular y porcentaje respecto de la Luna a
  384.400 km, sin normalización contra el máximo de un período.
- Fases/órbita: cuatro fases principales, búsquedas temporales, perigeos,
  apogeos, nodos y extremos de libración.
- Eventos: conjunciones con planetas/estrellas/cúmulos, earthshine/Luna fina,
  oportunidades de Luna llena, agregación, normalización, filtros y rango.
- Eclipses: detección y clasificación global lunar/solar, contactos,
  magnitudes/geometría y circunstancias topocéntricas locales; geometría 3D de
  la sombra solar para el widget espacial.
- Observación: direcciones, perfiles de altura, contexto “Tonight”, catálogos
  planetarios/estelares y búsqueda predictiva.
- Satélites: parseo TLE, SGP4 near-earth WGS72, TEME, reducción WGS84, búsquedas
  angulares y tránsitos solares/lunares de ISS/Tiangong.

Las fachadas `DailyAstronomyFacade`, `AstronomyRangeFacade`,
`AstronomyDirectionsFacade`, `MoonInstantFacade`, `AltitudeProfileFacade` y
`AstronomyEventsFacade` componen contratos equivalentes a la API, pero no son
endpoints HTTP. `includes/astronomy-data.php` decide `php` o `api` y el proxy PHP
mantiene la frontera del mismo origen.

## Eventos y fuentes

`includes/astronomy-events.php` es la única entrada web. Fases, ápsides, nodos,
libración, conjunciones y eclipses eligen fuente por grupo con precedencia base
persistida → variable de entorno → `api`. `auto` usa MariaDB sólo donde cubre el
intervalo contractual 1900–2050 y PHP fuera de cobertura. `compare` diagnostica,
no corrige fuentes. Una respuesta API válida vacía no activa fallback; una falla
técnica sí. Earthshine y observación de Luna llena se resuelven por fachada PHP.

## Explorador

Es un subproyecto público autocontenido bajo `explorador/`: interfaz, includes,
catálogo, assets, endpoint y tests propios. Produce NDJSON progresivo con
metadatos, filas y progreso; admite cancelación del cliente, rangos largos,
variables agrupadas, fases principales, series diarias, extremos locales,
relaciones y URL compartible. La ubicación llega explícitamente en cada request.
Su estado y límites canónicos están en `explorador/README.md`; el laboratorio de
`admin/` es otra superficie y no debe confundirse con esta versión pública.

## Luna 3D e imágenes

Las superficies autorizadas usan Three.js local desde `assets/js/vendor/`,
textura/color y DEM/normal maps de `assets/images/moon-three/`. La geometría
servidor se deriva de `MoonDiskAppearanceCalculator`; libración, orientación y
dirección solar pertenecen al instante/observador. El normal 8K es progresivo:
Luna interactiva según umbral y sólo bajo acciones específicas en visor de
portada/exportación de fecha favorita.

`luna-interactiva.php` usa módulo propio para proyectar etiquetas 3D. Catálogo
curado: `assets/data/moon-features.json`; alunizajes exitosos:
`moon-landings.json`; búsqueda completa offline: `moon-gazetteer.json`.
Geología oficial, traducción y enriquecimientos permanecen separados. La URL
conserva tiempo, capas, selección, zoom y rotación; enlaces desde escenas deben
preservar el instante observacional.

La densidad predeterminada `detail=auto` progresa con el zoom y limita etiquetas
por prioridad, diámetro, superficie y colisiones; un accidente puede conservar su
marker interactivo aunque el nombre no quepa. `main` y `more` permanecen como modos
explícitos compatibles.

Los nombres y fuentes de texturas actuales están en
`assets/images/moon-three/SOURCES.md`; incluye derivados `lroc_color_2k.jpg`,
`ldem_3_8bit.jpg`, `ldem_4_height.png`, `ldem_8_height.png` y normals. Las demás
imágenes lunares siguen con colección estática/`moon-image.php`; no todo el sitio
usa Three.js.

## Portada y “Esta noche”

`includes/home-tonight-scene.php` concentra la selección editorial y las escenas
que comparten Inicio, El cielo hoy y Esta noche. La ventana observacional procede
del contrato `tonight`: comienza y termina en los límites de oscuridad civil
calculados para la ubicación. Después de medianoche se conserva la noche iniciada
el día anterior hasta su final astronómico, sin un corte horario fijo. Las muestras,
contactos y ventanas se comparan como instantes completos contra el reloj real o
simulado y se descarta lo que ya terminó.

En Inicio, la prioridad del destacado nocturno es: eclipse lunar localmente visible,
Luna llena o Superluna, tránsito real de ISS/Tiangong frente a la Luna, encuentro
Luna–planeta y encuentro Luna–estrella. Un acercamiento satelital `very_close` puede
aparecer como información secundaria, pero no compite por el destacado principal.
La habilitación global, la superficie `tonight` y la relevancia editorial se aplican
antes de elegir eventos. Los eclipses permanecen destacados hasta
`last_visible_instant`, también después del máximo; su simulación especial sustituye
la escena ordinaria mientras el evento siga vigente.

Una Luna llena exacta dentro de la noche —aunque ocurra después de medianoche— o
durante el día civil previo conserva el texto prioritario durante esa noche. Se
clasifica como Superluna sólo al alcanzar el umbral administrable de tamaño aparente.
No se genera una escena de una Luna aislada: si coincide un encuentro relevante se
muestra la escena de ese encuentro sin quitar prioridad al texto de Luna llena. Los
accesos a Planificador y Fotografía usan el mejor momento restante de observación de
la Luna dentro de la misma noche. Luna nueva y cuartos no reciben este destacado.

`TonightCalculator` usa un umbral de cercanía de 10°. El resumen admite hasta dos
planetas y limita las estrellas secundarias; la escena conserva los objetos válidos
del instante representado. Si existen varias escenas, sus pestañas cambian en conjunto
texto, posiciones, hora y enlaces. Las recomendaciones de cráteres cercanos al
terminador se centralizan en `includes/moon-crater-recommendations.php`.

“El cielo hoy” calcula posición, visibilidad, iluminación, distancia, tamaño y fase
para un único instante de `moon/instant`, incluido `debug_now`. La etiqueta reserva
**Luna llena** para iluminación mayor o igual a 99 % y **Luna nueva** para iluminación
menor o igual a 1 %; fuera de esos límites corrige las clasificaciones amplias del
motor con el ángulo de ciclo y usa la fase descriptiva creciente o menguante.

El aviso superior de eclipses usa sólo acontecimientos localmente visibles y aún
futuros o en curso. Su anticipación `eclipse.upcoming_notice.days` es administrable
entre 1 y 90 días y tiene valor predeterminado 10. El aviso también permanece hasta
el último instante visible local.

Inicio muestra además los dos próximos hitos solares futuros —salida o puesta—
según el reloj real o simulado. Los nodos lunares ascendente y descendente forman
parte del catálogo público configurable y se presentan en Inicio, El cielo hoy y
Eventos; su migración inicial respeta cualquier configuración editorial ya tocada.

## Contenidos, SEO y Analytics

Artículos, relaciones dirigidas, trivias y “Sabías que” viven en `WEB_DB`; el
editor valida slugs y Markdown. HTML/iframe editorial no se permite. Los embeds
usan `[[embed url="…"]]` con allowlist y atributos impuestos por el renderer.
`que-podes-hacer.php` y `fuentes-y-creditos.php` son excepciones editoriales JSON
validadas desde `content-data/`.

`includes/seo.php` centraliza canonical, robots, Open Graph, Twitter y JSON-LD.
Artículos públicos incorporan `Article` + `BreadcrumbList` y breadcrumb visible.
`sitemap.php` genera `/astro/sitemap.xml`; `robots.txt` excluye rutas privadas y
técnicas. Galería y pruebas son `noindex,nofollow`; búsquedas internas son
`noindex,follow`; embeds y admin usan `noindex`.

`includes/analytics.php` carga GA4 con un ID público fijo y un wrapper tolerante
a fallos. Hay eventos PWA (`pwa_install_*`), trivias (`trivia_view`,
`trivia_answer`, `trivia_article_click`) y eventos de interacción definidos en
assets específicos. No se observó una plataforma local de consentimiento ni una
bandera que desactive GA4 en desarrollo. Cloudflare Analytics, si existe, es un
sistema externo distinto y no verificable en el repo.

## Navegación contextual a herramientas

Contrato vigente de la implementación del 25/10/2026. Inicio (cruces lunares y
destacados), «Lo próximo», Eventos lunares y El cielo esta noche ofrecen acciones
Planificador/Fotografía donde existe una oportunidad real para la ubicación activa.
Las acciones sustituyen/amplían el enlace fotográfico anterior, sin duplicarlo.
Planificador se representa con brújula, Fotografía con cámara, calendario con
calendario y notificaciones con campana. Son controles compactos compartidos con
`title`, nombre accesible, foco visible y área táctil; no sustituyen enlaces de
navegación general ni dependen del dibujo del icono para comunicar su función.
Se reutilizan `context-action`, `calendar-action` y `event-actions`.
Las fases, ápsides y otros fenómenos sin preparación observacional definida no
reciben estos enlaces. Visibilidad desconocida no equivale a una oportunidad.

### Responsabilidades y contexto

`includes/event-tool-context.php` centraliza elegibilidad y selección temporal en
`astronomyEventToolContext()`, con caché por evento y observador durante el request.
`includes/photography-links.php` conserva los constructores y renderers de enlaces.
`includes/photography-initial-scene.php` concentra los criterios temporales y de
observabilidad que reutilizan esos enlaces y la inicialización de Fotografía. Las vistas no hacen
sus propias búsquedas ni deciden visibilidad con textos o una fecha global aislada.

Los parámetros compartidos son `date`, `time` con segundos, `lat`, `lon`, `elevation`,
`event_type`, `event_time`, `observation_time`, y `event_id`/`event_object` cuando
están disponibles. Fotografía añade `scene`, `objects`, `horizon`, `aim` y
`time_offset`; no impone una focal editorial. `photographySelectableObjectIds()`
deriva los planetas y estrellas admitidos de `ConjunctionCatalog`, para que un
objeto transmitido no desaparezca al preparar la escena.

`astronomyToolLocationContext()` reutiliza el bloque central como fallback y admite
coordenadas temporales completas en la URL. Resuelve su zona IANA geográfica en el
servidor; no toma como autoridad una zona del navegador o de otro lugar y no guarda
esa ubicación como preferencia global. La validación temporal común admite segundos
sólo cuando la herramienta los solicita explícitamente; el contrato anterior de
minutos sigue vigente para los demás consumidores.

### Instantes y oportunidades

- **Planificador:** `planificador.php` inicializa el formulario desde la fecha y hora
  exactas de la referencia del evento; el request de direcciones conserva segundos.
- **Salida/puesta:** acepta `moonrise`/`moonset` o el cruce de
  `full_moon_observation` (`details.moon_event_time`). Mantiene ese cruce como
  `event_time` y hora base. Busca hacia adelante en salidas y hacia atrás en puestas,
  con la posición lunar existente, hasta alcanzar al menos 4° de altura geométrica.
  Usa la primera muestra de un minuto que alcanza 4° y no usa una demora fija.
  Si no alcanza esa altura, conserva la mayor altura muestreada de la misma
  aparición dentro de un límite de 18 horas. Valida la cercanía al horizonte y la
  dirección del cruce y termina al volver bajo el horizonte aparente.
- **Conjunción:** conserva el máximo como referencia. Si no es observable, busca la
  oportunidad más cercana en ±24 horas, con muestras de un minuto: al desplazar,
  Luna y objetos al menos a 4°, Sol a −6° o menos y separación hasta 10°. Si el
  instante recibido ya tiene Luna visible, objetos sobre el horizonte y cumple
  oscuridad y separación, se conserva sin exigir el nuevo margen de altura.
  Los umbrales existentes permanecen centralizados en el módulo fotográfico.
- **Eclipse:** exige clasificación local visible y `first_visible_instant` /
  `last_visible_instant` válidos y ordenados, provenientes del contrato normalizado
  de eventos. Mantiene el máximo si pertenece a esa ventana; si no, lo acota a ella.
  No inventa visibilidad desde el tipo global ni aplica el desplazamiento de 4°.
- **Esquema de Esta noche:** valida los objetos en el instante real del esquema;
  ese instante es la referencia de sus acciones. No sustituye la escena presentada
  por otra hora ni atribuye a un esquema un máximo astronómico diferente.
- **Luna llena nocturna:** sin escena de encuentro, elige la mayor altura lunar
  futura dentro de la ventana observacional y usa ese mismo instante para
  Planificador y Fotografía. Si hay un encuentro, sus controles conservan el
  instante propio de la escena.

En Fotografía, salida/puesta usa `base = event_time` y un `time_offset` calculado;
conjunciones/eclipses usan `base = observation_time` y offset inicial cero. El límite
habitual del deslizador se amplía si hace falta incluir el offset recibido. El
instante representado, la URL, la etiqueta horaria y el control se mantienen
sincronizados; los segundos se conservan y el offset suma tiempo transcurrido,
incluso al cambiar de fecha. El dominio de estos accesos es 1900–2050.

Estas reglas seleccionan una oportunidad astronómica; no aseguran cielo despejado,
ausencia de obstáculos ni éxito fotográfico. No modifican los algoritmos orbitales,
los contactos de eclipse o la convención de horizonte del renderer.

### Resolvedor de escena inicial

`photographyResolveInitialScene()` es la fuente única para la primera entrada de
`fotografia.php`. Primero resuelve tiempo y elementos; luego reutiliza
`photographyCompositionOrientation()` y `photographyFraming()`. No cambia los
cálculos astronómicos, las circunstancias locales de eclipses ni el centrado
interactivo posterior.

- **Escena externa:** conserva el instante recibido si la Luna está visible. Si
  está oculta pero a no más de 20° del horizonte, busca el instante a 4° más cercano
  dentro de 18 horas; salida sólo hacia adelante y puesta sólo hacia atrás. El
  umbral de cercanía reutiliza la banda de horizonte ya existente en la herramienta.
  Conserva la base recibida y expresa la corrección como `time_offset`. Para objetos
  secundarios usa la misma oportunidad conjunta de los enlaces. Un eclipse nunca
  se desplaza fuera de su oportunidad local para alcanzar esa altura.
- **Menú:** conserva ahora si la Luna es visible. En caso contrario busca la próxima
  salida real (hasta 28 días para ubicaciones polares), la usa como hora base y busca
  4° como desplazamiento. Si no hay oportunidad, lo informa en las condiciones de
  la tarjeta. Si la aparición no alcanza 4°, usa la mejor altura disponible con aviso.
- **Reglas acumulativas:** Luna por debajo de 10° añade horizonte; cuerpos soportados
  sobre el horizonte y a menos de 10° de separación añaden astros, sólo con Sol ≤ −6°.
  Una escena baja y cercana a otro astro incluye todo el conjunto. Los elementos
  expresamente sugeridos por una escena externa se conservan si tienen oportunidad
  conjunta; si no la hay en ±24 horas se omiten con un aviso.
- **Cámara:** sólo Luna usa 600 mm. Con horizonte o astros usa la focal sugerida por
  el encuadre existente (`maximum_focal_mm × 0.82`, acotada a 1–3000 mm). El centro
  automático incluye todos los elementos; la orientación conserva el predominio
  angular 1,15 y usa la preferencia sólo como desempate. Respeta orientación explícita.
- **Una sola inicialización:** `initial_scene_resolved=1` queda en formulario y URL;
  las URLs antiguas con focal y orientación explícitas también se consideran
  configuradas. Así, editar fecha, offset, elementos o cámara no vuelve a imponer
  los defaults. El equipo guardado restaura sensor y orientación preferida, pero
  no una focal que contradiga la composición inicial. El offset admite los límites
  combinados de búsqueda y el deslizador se amplía para representarlo.

El límite solar es una condición geométrica conservadora, no una predicción de
contraste, meteorología, contaminación lumínica ni horizonte obstruido.

### Validación realizada en desarrollo

En la entrega pasaron `tests/photography-links.php` con PHP normal y `php -n`,
`tests/photography-planner.php`, sintaxis PHP de los archivos afectados y sintaxis
JavaScript. Los fixtures cubren salida, puesta, referencia canónica, offsets hacia
4°, Luna rasante de Tromsø (máximo aproximado 0,24°), cruce 30/09 → 01/10, conjunción
con máximo oculto, eclipse con ventana local y casos sin oportunidad o con datos
incompletos. No se ejecutó una suite completa ni una validación orbital exhaustiva.

La navegación real en navegador local comprobó cinco contextos (salida, puesta,
medianoche, conjunción y eclipse): formulario/request exactos de Planificador y
coincidencia escena/deslizador/hora/ubicación de Fotografía. Inicio, Eventos y Esta
noche se comprobaron en anchos de 390 y 1280 px, sin desbordamientos ni acciones
repetidas dentro del mismo grupo. No se generaron capturas ni se probó/desplegó en
producción. Esta actualización documental registra esa evidencia; no vuelve a
ejecutar pruebas ni implica publicación de los cambios.

## Ubicación y tiempo

`astronomyLocationContext()` es la fuente única: bloque atómico de latitud,
longitud, elevación y zona IANA en cookies versionadas. El servidor resuelve la
zona desde coordenadas con el dataset local `includes/timezone-geo`; nunca confía
en el timezone del navegador. La etiqueta puede enriquecerse con Nominatim.
Fallback: Buenos Aires. La simulación temporal sólo se habilita en entorno local
o sesión administrativa autorizada y alimenta `window.siteTimeContext`.
